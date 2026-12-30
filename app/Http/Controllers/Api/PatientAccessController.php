<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Middleware\ResolvePatientPerson;
use App\Http\Requests\Api\PatientAccessHistoryRequest;
use App\Http\Requests\Api\PatientAccessRequest;
use App\Services\PatientPortal\PatientAccessHistoryService;
use Illuminate\Http\JsonResponse;

/**
 * Who may see the dossiers of the patient now, and who did what before (ticket PatientPortaal 25).
 * Only for the patient (patient/me with a bearer token): not under patient/{id} and not for delegates.
 */
class PatientAccessController extends Controller
{
    public function __construct(private readonly PatientAccessHistoryService $history) {}

    /**
     * Current access per sale (dossier).
     *
     * Who may see each sale of the patient now: the patient, delegates with an active mandate (with the name given in
     * the invitation, the rights and the end date), open invitations (these give no access yet) and staff. Staff are
     * never named: only "Medewerker Privatescan" or "Medewerker Herniapoli", after the department of the sale. This is
     * the current state only; what happened before is in GET access-history.
     *
     * @group Patient access
     *
     * @responseField data[].sale object The sale `{id, label}`.
     * @responseField data[].patient object The patient: `{person_id, name, permissions, can_act}`, always all rights.
     * @responseField data[].delegates object[] Active mandates: `{mandate_id, name, permissions, can_act, since, valid_until}`. `name` is the name given in the invitation.
     * @responseField data[].pending_invitations object[] Invitations not yet accepted; no access until accepted: `{mandate_id, name, permissions, can_act, invitation_expires_at, valid_until}`.
     * @responseField data[].staff object `{label}`: "Medewerker Privatescan" or "Medewerker Herniapoli", never a name.
     * @responseField meta.not_recorded string What the access history does not contain.
     * @responseField meta.actor_labels string How actors are named.
     *
     * @response 200 scenario="Success" {"data":[{"sale":{"id":"101","label":"Privatescan"},"patient":{"person_id":12,"name":"Fictieve Patiënt","permissions":["dossier","documents","messages"],"can_act":true},"delegates":[{"mandate_id":7,"name":"Fictieve Gemachtigde","permissions":["dossier","documents"],"can_act":false,"since":"2026-12-30T10:00:00+01:00","valid_until":"2027-06-30T23:59:59+02:00"}],"pending_invitations":[{"mandate_id":9,"name":"Fictieve Tweede","permissions":["messages"],"can_act":false,"invitation_expires_at":"2027-01-06T10:00:00+01:00","valid_until":"2027-06-30T23:59:59+02:00"}],"staff":{"label":"Medewerker Privatescan"}}],"meta":{"not_recorded":"Inzage door de patiënt zelf en gewone inzage door medewerkers wordt niet vastgelegd en staat daarom niet in deze historie. Wel vastgelegd: uitnodigingen en machtigingen, inzage, downloads en wijzigingen door gemachtigden, geweigerde aanroepen van gemachtigden en sessies waarin een medewerker het portaal als de patiënt bekeek.","actor_labels":"Een gemachtigde staat met de naam die bij de uitnodiging is opgegeven. Een medewerker staat nooit met naam, alleen als \"Medewerker Privatescan\" of \"Medewerker Herniapoli\"."}}
     * @response 401 scenario="No bearer token (an API key is not accepted)" {"error":"Unauthorized"}
     * @response 403 scenario="Caller is not a patient (e.g. a clinic-portal account)" {"message":"Forbidden"}
     * @response 422 scenario="Sale of another patient" {"message":"The selected sale id is invalid.","errors":{"sale_id":["The selected sale id is invalid."]}}
     */
    public function index(PatientAccessRequest $request): JsonResponse
    {
        $saleId = $request->validated('sale_id');

        return response()->json([
            'data' => $this->history->currentAccess(ResolvePatientPerson::person($request), $saleId !== null ? (int) $saleId : null),
            'meta' => $this->meta(),
        ]);
    }

    /**
     * Access history: who did what with the dossiers.
     *
     * Events newest first: invitations (sent, resent, cancelled, declined), mandates granted and revoked, views and
     * downloads by delegates, changes by delegates (message, conversation, upload), delegate calls refused on the rights
     * of the mandate (`outcome` denied) and sessions in which staff viewed the portal as the patient (impersonation).
     *
     * Not recorded, and therefore never in this list: views by the patient and normal views by staff. Retention: the
     * same as the logbook of Privatescan, nothing is deleted automatically. Actors: a delegate with the name given in
     * the invitation, staff never by name, only "Medewerker Privatescan" or "Medewerker Herniapoli".
     *
     * Paging by cursor: pass `meta.next_before` as `before` for the next page; null means this is the last page.
     * Events added while paging appear before the first page and never shift a later page. No IP, purpose, message
     * text, document name or medical content in this answer: objects only have a category and an id.
     *
     * @group Patient access
     *
     * @responseField data[].id integer Id of the event; also the cursor for `before`.
     * @responseField data[].source object `{type, id}`: the logbook record behind the event. Types: mandate_log, share_log, access_log, impersonation_log.
     * @responseField data[].occurred_at string ISO 8601, Europe/Amsterdam.
     * @responseField data[].dossier_holder object The patient: `{person_id, name}`.
     * @responseField data[].actor object `{category, label}`. Categories: patient, delegate, staff, share_recipient (the recipient of a share link, by the name the patient gave).
     * @responseField data[].action string invitation, mandate_granted, mandate_revoked, mandate_changed, viewed, downloaded, changed, impersonation, share_granted, share_revoked, share_code (code mailed to the recipient) or share_opened (code entered: success or denied).
     * @responseField data[].outcome string success, denied, sent, resent, cancelled, declined, started or stopped.
     * @responseField data[].object object `{category, id}`. Categories: mandate, dossier, appointment, form, action, document, conversation, message, portal_session, share, info_card. `id` is null for a list. For a download the document id of GET documents; for an upload the id of POST documents; for an info card the card id of GET info-cards.
     * @responseField data[].sale object|null The sale `{id, label}`; null for an impersonation session (covers all sales, so it is in every sale_id filter).
     * @responseField data[].mandate_id integer|null The mandate the event is about.
     * @responseField data[].share_id integer|null The share the event is about (ticket PatientPortaal 26); `permissions` then holds its actions (view, download).
     * @responseField data[].permissions string[]|null The rights of the mandate at the time of the event.
     * @responseField data[].can_act boolean|null Whether the mandate allowed acting, at the time of the event.
     * @responseField data[].valid_until string|null End of the mandate at the time of the event (ISO 8601, Europe/Amsterdam).
     * @responseField meta.next_before integer|null Cursor for the next page; null on the last page.
     * @responseField meta.not_recorded string What this history does not contain.
     * @responseField meta.retention string How long the history is kept.
     * @responseField meta.actor_labels string How actors are named.
     *
     * @response 200 scenario="Success" {"data":[{"id":1250,"source":{"type":"access_log","id":1250},"occurred_at":"2026-12-30T14:05:00+01:00","dossier_holder":{"person_id":12,"name":"Fictieve Patiënt"},"actor":{"category":"delegate","label":"Fictieve Gemachtigde"},"action":"downloaded","outcome":"success","object":{"category":"document","id":456},"sale":{"id":"101","label":"Privatescan"},"mandate_id":7,"permissions":["dossier","documents"],"can_act":false,"valid_until":"2027-06-30T23:59:59+02:00"},{"id":1201,"source":{"type":"impersonation_log","id":1201},"occurred_at":"2026-12-30T09:00:00+01:00","dossier_holder":{"person_id":12,"name":"Fictieve Patiënt"},"actor":{"category":"staff","label":"Medewerker Privatescan"},"action":"impersonation","outcome":"started","object":{"category":"portal_session","id":null},"sale":null,"mandate_id":null,"permissions":null,"can_act":null,"valid_until":null}],"meta":{"per_page":15,"next_before":1201,"not_recorded":"Inzage door de patiënt zelf en gewone inzage door medewerkers wordt niet vastgelegd en staat daarom niet in deze historie. Wel vastgelegd: uitnodigingen en machtigingen, inzage, downloads en wijzigingen door gemachtigden, geweigerde aanroepen van gemachtigden en sessies waarin een medewerker het portaal als de patiënt bekeek.","retention":"Deze historie komt uit het logboek van Privatescan en wordt even lang bewaard als dat logboek; er wordt niets automatisch verwijderd.","actor_labels":"Een gemachtigde staat met de naam die bij de uitnodiging is opgegeven. Een medewerker staat nooit met naam, alleen als \"Medewerker Privatescan\" of \"Medewerker Herniapoli\"."}}
     * @response 200 scenario="Success (empty)" {"data":[],"meta":{"per_page":15,"next_before":null,"not_recorded":"Inzage door de patiënt zelf en gewone inzage door medewerkers wordt niet vastgelegd en staat daarom niet in deze historie. Wel vastgelegd: uitnodigingen en machtigingen, inzage, downloads en wijzigingen door gemachtigden, geweigerde aanroepen van gemachtigden en sessies waarin een medewerker het portaal als de patiënt bekeek.","retention":"Deze historie komt uit het logboek van Privatescan en wordt even lang bewaard als dat logboek; er wordt niets automatisch verwijderd.","actor_labels":"Een gemachtigde staat met de naam die bij de uitnodiging is opgegeven. Een medewerker staat nooit met naam, alleen als \"Medewerker Privatescan\" of \"Medewerker Herniapoli\"."}}
     * @response 401 scenario="No bearer token (an API key is not accepted)" {"error":"Unauthorized"}
     * @response 403 scenario="Caller is not a patient (e.g. a clinic-portal account)" {"message":"Forbidden"}
     * @response 422 scenario="Unknown filter value, or to before from" {"message":"The to field must be a date after or equal to from.","errors":{"to":["The to field must be a date after or equal to from."]}}
     */
    public function history(PatientAccessHistoryRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $page = $this->history->history(ResolvePatientPerson::person($request), $validated);

        return response()->json([
            'data' => $page['data'],
            'meta' => [
                'per_page'    => (int) ($validated['per_page'] ?? 15),
                'next_before' => $page['next_before'],
                ...$this->meta(),
            ],
        ]);
    }

    /**
     * @return array{not_recorded: string, retention: string, actor_labels: string}
     */
    private function meta(): array
    {
        return [
            'not_recorded' => PatientAccessHistoryService::NOT_RECORDED,
            'retention'    => PatientAccessHistoryService::RETENTION,
            'actor_labels' => PatientAccessHistoryService::ACTOR_LABELS,
        ];
    }
}
