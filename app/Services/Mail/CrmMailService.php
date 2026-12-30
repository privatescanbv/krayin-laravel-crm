<?php

namespace App\Services\Mail;

use App\Enums\EmailTemplateCode;
use App\Enums\PersonPreferenceKey;
use App\Mail\PatientEmailChangeConfirmationMail;
use App\Mail\PatientEmailChangedNoticeMail;
use App\Mail\PatientMandateInvitationMail;
use App\Mail\PatientShareInvitationMail;
use App\Mail\TwoFactorCodeMail;
use App\Models\PatientMandate;
use App\Models\PatientShare;
use App\Models\PersonPreference;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use SensitiveParameter;
use Throwable;
use Webkul\Contact\Models\Person;
use Webkul\Email\Enums\EmailFolderEnum;
use Webkul\Email\Mails\Email as EmailMailable;
use Webkul\Email\Models\Email as EmailModel;
use Webkul\Email\Models\Folder;
use Webkul\Email\Repositories\EmailRepository;
use Webkul\EmailTemplate\Models\EmailTemplate;

/**
 * Single entry-point for all outbound email in the application.
 *
 * Responsibilities:
 *  - Look up and render DB-backed EmailTemplates to final HTML + subject via EmailTemplateRenderingService.
 *  - Persist email records (EmailModel) through EmailRepository so every sent message is tracked in the CRM.
 *  - Dispatch outbound mail via Laravel's Mail facade (send for synchronous, queue for async).
 *  - Check per-person notification preferences before sending notification emails.
 *
 * Entry points used by callers:
 *  - {@see createEmail()}           – persist without sending (e.g. AFB dispatch attaches files first).
 *  - {@see sendEmail()}             – send a pre-persisted email record and move it to a folder.
 *  - {@see createAndMaybeSend()}    – create + conditionally send in one call (admin mail UI).
 *  - {@see sendToPersonTemplate()}  – render a template and send to a Person, honouring opt-out preferences.
 *  - {@see sendTwoFactorCode()}     – send a 2FA code; stores a copy on the person.
 *  - {@see renderTemplate()}        – render only (for preview or external send logic).
 *  - {@see renderHtmlForEntities()} – render by code/name string with entity variable resolution.
 */
class CrmMailService
{
    public function __construct(
        private readonly EmailRepository $emailRepository,
        private readonly EmailTemplateRenderingService $templateRendering,
        private readonly CrmReplyQuoteWrapper $replyQuoteWrapper,
    ) {}

    /**
     * Render a DB email template by code.
     *
     * @return array{subject: string, html: string, template: EmailTemplate}
     *
     * @throws ModelNotFoundException when template not found
     */
    public function renderTemplate(EmailTemplateCode $templateIdentifier, array $variables = []): array
    {
        $template = EmailTemplate::byCodeEnum($templateIdentifier)->firstOrFail();

        $rendered = $this->templateRendering->render($template, $variables);

        return [
            'subject'  => $rendered['subject'],
            'html'     => $rendered['html'],
            'template' => $template,
        ];
    }

    /**
     * Create an email record (same pathway as Admin mail UI).
     */
    public function createEmail(array $data): EmailModel
    {
        if (! empty($data['parent_id']) && ! empty($data['reply'])) {
            $parent = EmailModel::query()->find($data['parent_id']);

            if ($parent) {
                $data['reply'] = $this->replyQuoteWrapper->ensureReplyBodyWrapped(
                    (string) $data['reply'],
                    $parent,
                );
            }
        }

        return $this->emailRepository->create($data);
    }

    /**
     * Send an already created email and optionally move it to a folder.
     */
    public function sendEmail(EmailModel $email, EmailFolderEnum|string|null $folderAfterSend = null): void
    {
        Mail::send(new EmailMailable($email));

        $folderName = match (true) {
            $folderAfterSend instanceof EmailFolderEnum => $folderAfterSend->getFolderName(),
            is_string($folderAfterSend)                 => $folderAfterSend,
            default                                     => EmailFolderEnum::sentFolderNameForMailbox($email->mailbox_key),
        };

        $folder = Folder::where('name', $folderName)->first();

        if ($folder) {
            $this->emailRepository->update([
                'folder_id' => $folder->id,
            ], $email->id);
        }
    }

    /**
     * Create + optionally send (used by Admin mail UI).
     */
    public function createAndMaybeSend(array $data, bool $isDraft, EmailFolderEnum|string|null $folderAfterSend = null): EmailModel
    {
        $email = $this->createEmail($data);

        if (! $isDraft) {
            $this->sendEmail($email, $folderAfterSend);
        }

        return $email;
    }

    /**
     * Render a template (looked up by code or name) with entity-resolved variables.
     *
     * @param  array<string, mixed>  $entities  e.g. ['order' => 42, 'person' => 7]
     * @return array{subject: string, html: string}
     *
     * @throws RuntimeException when template not found
     */
    public function renderHtmlForEntities(string $codeOrName, array $entities): array
    {
        $template = EmailTemplate::byCode($codeOrName)
            ->orWhere('name', $codeOrName)
            ->first();

        if (! $template) {
            throw new RuntimeException("Email template '$codeOrName' not found.");
        }

        $variables = $this->templateRendering->resolveVariablesFromEntities($entities);
        $html = $this->templateRendering->renderTemplateToHTML($template, $variables);
        $subject = $this->templateRendering->interpolateTemplate($template->subject, $variables);

        return ['subject' => $subject, 'html' => $html];
    }

    /**
     * Render a template and send it to a person.
     *
     * @param  array{lead_id?: string|int|null, sales_lead_id?: string|int|null}  $linkEmailToEntities
     * @return true if email has been sent, otherwise false on failure
     */
    public function sendToPersonTemplate(
        Person $person,
        EmailTemplateCode $templateIdentifier,
        array $variables = [],
        array $linkEmailToEntities = [],
        bool $isNotify = true
    ): bool {
        if ($isNotify) {
            $emailEnabled = PersonPreference::getValueForPerson(
                $person->id,
                PersonPreferenceKey::EMAIL_NOTIFICATIONS_ENABLED
            );

            if (! $emailEnabled) {
                Log::info('Skipping email notification: person has disabled email notifications', [
                    'person_id' => $person->id,
                    'template'  => $templateIdentifier->value,
                ]);

                return false;
            }
        }
        $rendered = $this->renderTemplate($templateIdentifier, $variables);

        return $this->sendToPersonHtml(
            $person,
            $rendered['subject'],
            $rendered['html'],
            $linkEmailToEntities
        );
    }

    /**
     * Invitation for a mandate (ticket PatientPortaal 23), without a copy in the CRM: the links hold the token and the
     * activation. With $activationUrl (the CRM just made an account for the recipient) one mail with both links.
     */
    public function sendMandateInvitation(PatientMandate $mandate, string $holderName, #[SensitiveParameter] string $acceptUrl, #[SensitiveParameter] ?string $activationUrl = null): void
    {
        // The template renderer does not escape.
        $rendered = $this->renderTemplate(
            $activationUrl === null ? EmailTemplateCode::PATIENT_MANDATE_INVITATION : EmailTemplateCode::PATIENT_MANDATE_INVITATION_NEW_ACCOUNT,
            [
                'recipient_name'  => e($mandate->recipient_name),
                'holder_name'     => e($holderName),
                'accept_url'      => e($acceptUrl),
                'activation_url'  => e((string) $activationUrl),
                'link_valid_days' => (int) config('patient_portal.mandates.invitation_valid_days'),
            ],
        );

        Mail::to($mandate->recipient_email)->send(new PatientMandateInvitationMail($rendered['subject'], $rendered['html']));
    }

    /**
     * Neutral invitation to the recipient of a share (ticket PatientPortaal 26): who shared, the link and its last day.
     * No title, type, number of documents or medical text. Not stored in the CRM mailbox: the link holds the token.
     */
    public function sendShareInvitation(PatientShare $share, string $holderName, #[SensitiveParameter] string $openUrl): void
    {
        // The template renderer does not escape.
        $rendered = $this->renderTemplate(EmailTemplateCode::PATIENT_SHARE_INVITATION, [
            'recipient_name' => e($share->recipient_name),
            'holder_name'    => e($holderName),
            'open_url'       => e($openUrl),
            'valid_until'    => $share->valid_until->setTimezone(config('app.timezone'))->format('d-m-Y'),
        ]);

        Mail::to($share->recipient_email)->send(new PatientShareInvitationMail($rendered['subject'], $rendered['html']));
    }

    /**
     * Periodic reminder to the patient of an active mandate (ticket PatientPortaal 23): who, since when, and a link to
     * the portal. Neutral: no sale, product, purpose or document. Always sent (a security notice, not a notification),
     * kept in the mail history of the person; without an address nothing is sent and only the person id is logged.
     */
    public function sendMandateReminder(PatientMandate $mandate): bool
    {
        return $this->sendToPersonTemplate($mandate->person, EmailTemplateCode::PATIENT_MANDATE_REMINDER, [
            'holder_name'    => e((string) $mandate->person->name),
            'recipient_name' => e($mandate->recipient_name),
            'since'          => $mandate->accepted_at->setTimezone(config('app.timezone'))->format('d-m-Y'),
            'portal_url'     => e(rtrim((string) config('services.portal.patient.web_url'), '/').config('patient_portal.mandates.overview_path')),
        ], isNotify: false);
    }

    /**
     * Confirmation link for a new login address of the patient portal (ticket PatientPortaal 30), only to that address.
     */
    public function sendEmailChangeConfirmation(string $newEmail, string $personName, #[SensitiveParameter] string $verifyUrl): void
    {
        $rendered = $this->renderTemplate(EmailTemplateCode::PATIENT_EMAIL_CHANGE_CONFIRMATION, [
            'person_name'      => e($personName),
            'verify_url'       => e($verifyUrl),
            'link_valid_hours' => (int) config('patient_portal.email_change.token_valid_hours'),
        ]);

        Mail::to($newEmail)->send(new PatientEmailChangeConfirmationMail($rendered['subject'], $rendered['html']));
    }

    /**
     * Neutral notice to the old login address after the change: no new address, no link.
     */
    public function sendEmailChangedNotice(string $oldEmail, string $personName): void
    {
        $rendered = $this->renderTemplate(EmailTemplateCode::PATIENT_EMAIL_CHANGED_NOTICE, ['person_name' => e($personName)]);

        Mail::to($oldEmail)->send(new PatientEmailChangedNoticeMail($rendered['subject'], $rendered['html']));
    }

    /**
     * Send a 2FA code directly (not queued, so a failure reaches the caller) and, when the
     * Keycloak user is a Person, store a copy on that person so staff can see what was sent and
     * when. Employees/clinic users have no Person.
     *
     * @throws Throwable when rendering or sending fails
     */
    public function sendTwoFactorCode(string $email, string $code, ?string $keycloakUserId = null): void
    {
        $rendered = $this->renderTemplate(EmailTemplateCode::TWO_FACTOR_CODE, ['code' => $code]);

        Mail::to($email)->send(new TwoFactorCodeMail($rendered['subject'], $rendered['html']));

        $person = filled($keycloakUserId)
            ? Person::query()->where('keycloak_user_id', $keycloakUserId)->first()
            : null;

        if (! $person) {
            return;
        }

        try {
            $this->emailRepository->create([
                'subject'   => $rendered['subject'],
                'reply'     => $rendered['html'],
                'reply_to'  => [$email],
                'name'      => $person->name,
                'source'    => 'system',
                'user_type' => 'user',
                'person_id' => $person->id,
            ]);
        } catch (Throwable $e) {
            Log::warning('2FA code mail sent, but storing the copy failed', [
                'person_id' => $person->id,
                'error'     => $e->getMessage(),
            ]);
        }
    }

    /**
     * Store + queue a system email to a person (patient/customer).
     *
     * @return true if email has been send, otherwise false on failure (e.g. no email address)
     */
    private function sendToPersonHtml(
        Person $person,
        string $subject,
        string $htmlContent,
        array $linkEmailToEntities
    ): bool {
        try {
            $recipientEmail = $person->findDefaultEmailOrError();
        } catch (Exception $e) {
            Log::error('Failed to send email: person has no default email address', [
                'person_id' => $person->id,
                'error'     => $e->getMessage(),
            ]);

            return false;
        }

        $data = [
            'subject'   => $subject,
            'reply'     => $htmlContent,
            'reply_to'  => [$recipientEmail], // recipient (stored in reply_to for system emails)
            'name'      => $person->name,
            'source'    => 'system',
            'user_type' => 'user',
            'person_id' => $person->id,
        ];
        $email = $this->emailRepository->createWith($data, $linkEmailToEntities);

        Log::info('Sending CRM email to person', [
            'person_id' => $person->id,
            'email_id'  => $email->id,
            'to'        => $recipientEmail,
            'subject'   => $subject,
        ]);

        Mail::to($recipientEmail)->queue(new EmailMailable($email));

        return true;
    }
}
