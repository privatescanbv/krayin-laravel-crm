<?php

namespace App\Services\Anamnesis;

use App\Enums\FormStatus;
use App\Enums\FormType;
use App\Enums\NotificationReferenceType;
use App\Events\PatientFormCompletedEvent;
use App\Events\PatientFormStatusUpdatedEvent;
use App\Events\PatientNotifyEvent;
use App\Exceptions\GvlFormNotAllowedException;
use App\Jobs\FetchGvlFormAnswers;
use App\Models\Anamnesis;
use App\Models\AnamnesisGvlForm;
use App\Models\PatientNotification;
use App\Models\SalesLead;
use App\Services\FormService;
use App\Support\LeadReference;
use Carbon\CarbonInterface;
use Closure;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Het enige schrijfpad naar anamnesis_gvl_forms. Regels:
 *
 * 1. Per anamnese nooit twee formulieren van hetzelfde type.
 * 2. Per patient en type maximaal een open (niet ingevuld) formulier.
 * 3. Alleen een leeg formulier (status nieuw) kan worden verwijderd; de Forms-app beslist dat.
 * 4. Een (deels) ingevuld formulier kan worden ingetrokken: het blijft bewaard, maar telt nergens meer mee.
 *
 * Elke wijziging gaat via het model, zodat de observer de logregel schrijft.
 */
class GvlFormService
{
    public function __construct(
        private readonly FormService $formService,
        private readonly FormDeadline $deadlines,
    ) {}

    /**
     * Waarom dit type niet op deze anamnese gezet mag worden, of null als het mag.
     */
    public function blockReason(Anamnesis $anamnesis, FormType $type): ?string
    {
        $own = $anamnesis->exists ? $this->formsOfType($anamnesis, $type) : collect();

        if ($own->isNotEmpty()) {
            $open = $own->first(fn (AnamnesisGvlForm $form) => $this->isOpen($form));

            return match (true) {
                $open === null      => "{$type->label()} is al ingevuld op deze anamnese. Gebruik Overnemen voor Order of Sales voor een nieuwe.",
                $this->isNew($open) => "{$type->label()} staat al op deze anamnese. Verwijder dat formulier eerst.",
                default             => "{$type->label()} wordt al ingevuld door de patiënt. Een tweede kan niet.",
            };
        }

        if ($anamnesis->person_id === null) {
            return null;
        }

        $elsewhere = $this->openElsewhere($anamnesis, $type);

        if ($elsewhere === null) {
            return null;
        }

        $where = $this->entityLabel($elsewhere->anamnesis);

        return $this->isNew($elsewhere)
            ? "{$type->label()} staat al open bij {$where}. Verwijder dat formulier eerst."
            : "{$type->label()} wordt al ingevuld bij {$where}. Een tweede kan niet.";
    }

    /**
     * Het open formulier van dit type van dezelfde patient op een andere anamnese.
     */
    public function openElsewhere(Anamnesis $anamnesis, FormType $type): ?AnamnesisGvlForm
    {
        if ($anamnesis->person_id === null) {
            return null;
        }

        return AnamnesisGvlForm::query()
            ->where('gvl_form_type', $type)
            ->where('anamnesis_id', '!=', $anamnesis->id)
            ->whereNull('withdrawn_at')
            ->where(fn (Builder $query) => $this->whereOpen($query))
            ->whereHas('anamnesis', fn (Builder $query) => $query->where('person_id', $anamnesis->person_id))
            ->with(['anamnesis.order', 'anamnesis.sales', 'anamnesis.lead'])
            ->first();
    }

    /**
     * @param  iterable<FormType>  $types
     * @return array{allowed: list<FormType>, blocked: array<string, string>}
     */
    public function typeOptions(Anamnesis $anamnesis, iterable $types): array
    {
        $allowed = [];
        $blocked = [];

        foreach ($types as $type) {
            $reason = $this->blockReason($anamnesis, $type);

            if ($reason === null) {
                $allowed[] = $type;
            } else {
                $blocked[$type->value] = $reason;
            }
        }

        return ['allowed' => $allowed, 'blocked' => $blocked];
    }

    /**
     * Zet een formulier klaar in het patientportaal en koppelt het aan de anamnese.
     *
     * @throws GvlFormNotAllowedException
     * @throws Exception als de Forms-app het formulier niet kan maken
     */
    public function attach(Anamnesis $anamnesis, FormType $type): AnamnesisGvlForm
    {
        [$form, $formLink] = $this->locked($anamnesis->person_id, $type, function () use ($anamnesis, $type) {
            $this->assertAllowed($anamnesis, $type);

            [$formId, $formLink, $existed] = $this->requestPortalForm($anamnesis, $type);

            if (AnamnesisGvlForm::where('gvl_form_id', $formId)->exists()) {
                throw new GvlFormNotAllowedException("Formulier {$formId} is al gekoppeld aan een andere anamnese.");
            }

            try {
                $form = DB::transaction(fn () => AnamnesisGvlForm::create([
                    'anamnesis_id'  => $anamnesis->id,
                    'gvl_form_id'   => $formId,
                    'gvl_form_type' => $type,
                    'deadline_at'   => $this->deadlines->forCreation($type, now()),
                ]));
            } catch (Throwable $exception) {
                if (! $existed) {
                    $this->discardPortalForm($formId);
                }

                throw $exception;
            }

            return [$form, $formLink];
        });

        PatientNotifyEvent::dispatch(
            $anamnesis->person_id,
            $formLink,
            $type->isDiagnosisForm() ? NotificationReferenceType::DIAGNOSIS_FORM : NotificationReferenceType::GVL_FORM,
            $form->gvl_form_id,
            false,
            auth()->id()
        );

        return $form;
    }

    /**
     * Koppelt een al bestaand portaalformulier (overnemen, herstellen). Geef bij overnemen de deadline van het
     * bronformulier mee (`deadline_at`, ook null): de koppeling is nieuw, de deadline niet.
     *
     * @param  array<string, mixed>  $attributes
     *
     * @throws GvlFormNotAllowedException
     */
    public function link(Anamnesis $target, array $attributes, string $auditVerb = 'aangemaakt'): AnamnesisGvlForm
    {
        $form = new AnamnesisGvlForm($attributes + ['gvl_form_type' => FormType::PrivateScan]);
        $form->anamnesis_id = $target->id;
        $form->auditVerb = $auditVerb;

        $type = $form->gvl_form_type;

        if ($form->gvl_form_status === FormStatus::Completed) {
            if ($this->formsOfType($target, $type)->isNotEmpty()) {
                throw new GvlFormNotAllowedException("{$type->label()} staat al op deze anamnese.");
            }
        } else {
            $this->assertAllowed($target, $type);
        }

        DB::transaction(fn () => $form->save());

        return $form;
    }

    /**
     * Wijzigt of wist de uiterste invuldatum van een open formulier. Status en koppeling worden in dezelfde
     * transactie opnieuw gelezen, zodat een formulier dat intussen is voltooid, ingetrokken of verplaatst niet meer
     * wijzigt. De observer schrijft de logregel in die transactie.
     *
     * @throws GvlFormNotAllowedException als het formulier niet (meer) open is of niet bij de anamnese hoort
     */
    public function updateDeadline(AnamnesisGvlForm $form, string $anamnesisId, ?CarbonInterface $deadline): AnamnesisGvlForm
    {
        return DB::transaction(function () use ($form, $anamnesisId, $deadline) {
            $current = AnamnesisGvlForm::whereKey($form->getKey())->lockForUpdate()->first()
                ?? throw new GvlFormNotAllowedException('Dit formulier is al verwijderd.');

            if ($current->anamnesis_id !== $anamnesisId) {
                throw new GvlFormNotAllowedException('Formulier behoort niet tot deze anamnese.');
            }

            if (! $current->isOpen()) {
                throw new GvlFormNotAllowedException('Dit formulier is voltooid of ingetrokken. De uiterste invuldatum kan niet meer worden gewijzigd.');
            }

            $current->deadline_at = $deadline;

            if ($current->isDirty('deadline_at')) {
                $current->save();
            }

            return $current;
        });
    }

    /**
     * Verwijdert een leeg formulier, ook uit de Forms-app.
     *
     * @throws GvlFormNotAllowedException als het formulier (deels) is ingevuld
     * @throws Exception als de Forms-app niet meewerkt
     */
    public function detach(AnamnesisGvlForm $form, ?string $note = null): void
    {
        $anamnesis = $form->anamnesis;

        $this->locked($anamnesis?->person_id, $form->gvl_form_type, function () use ($form, $anamnesis, $note) {
            $current = $form->fresh() ?? throw new GvlFormNotAllowedException('Dit formulier is al verwijderd.');

            if (! $this->isNew($current)) {
                throw new GvlFormNotAllowedException('Dit formulier is (deels) ingevuld en kan niet worden verwijderd. Trek het in.');
            }

            $isLastReference = ! $this->hasOtherReferences($current);

            if ($current->gvl_form_id && $isLastReference) {
                $note = $this->deletePortalForm($current) ?? $note;
            }

            DB::transaction(function () use ($current, $anamnesis, $note, $isLastReference) {
                if ($isLastReference) {
                    $this->deletePatientNotifications($current, $anamnesis);
                }

                $current->auditNote = $note;
                $current->delete();
            });
        });
    }

    /**
     * Trekt een (deels) ingevuld formulier in. De antwoorden blijven bewaard; het formulier is niet meer
     * actief, gaat niet naar de kliniek en houdt een nieuw formulier niet tegen. De Forms-app houdt het formulier, maar
     * toont het de patient niet meer, tenzij een andere actieve anamnese hetzelfde formulier gebruikt.
     *
     * @throws GvlFormNotAllowedException als het formulier leeg of al ingetrokken is
     * @throws Exception als de Forms-app niet meewerkt
     */
    public function withdraw(AnamnesisGvlForm $form, ?string $note = null): void
    {
        $anamnesis = $form->anamnesis;

        $this->locked($anamnesis?->person_id, $form->gvl_form_type, function () use ($form, $anamnesis, $note) {
            $current = $form->fresh() ?? throw new GvlFormNotAllowedException('Dit formulier is al verwijderd.');

            if ($current->isWithdrawn()) {
                throw new GvlFormNotAllowedException('Dit formulier is al ingetrokken.');
            }

            if ($this->isNew($current)) {
                throw new GvlFormNotAllowedException('Dit formulier is nog leeg. Verwijder het in plaats van intrekken.');
            }

            $this->withdrawInPortal($current);

            DB::transaction(function () use ($current, $anamnesis, $note) {
                if (! $this->hasOtherReferences($current)) {
                    $this->deletePatientNotifications($current, $anamnesis);
                }

                // Maakt de plek vrij voor een nieuw formulier van dit type op deze anamnese.
                $current->duplicate_seq = $this->highestDuplicateSeq($current->anamnesis_id, $current->gvl_form_type) + 1;
                $current->withdrawn_at = now();
                $current->auditNote = $note;
                $current->save();
            });
        });
    }

    /**
     * Verbergt het formulier voor de patient in de Forms-app, tenzij een andere actieve anamnese het nog gebruikt.
     *
     * @return bool false als er niets naar de Forms-app ging
     *
     * @throws Exception als de Forms-app niet meewerkt
     */
    public function withdrawInPortal(AnamnesisGvlForm $form): bool
    {
        $stillInUse = AnamnesisGvlForm::query()
            ->where('gvl_form_id', $form->gvl_form_id)
            ->where('id', '!=', $form->id)
            ->whereNull('withdrawn_at')
            ->exists();

        if (! $form->gvl_form_id || $stillInUse) {
            return false;
        }

        $this->formService->withdrawForm((int) $form->gvl_form_id);

        return true;
    }

    /**
     * Verwijdert de lege formulieren van een anamnese en geeft terug hoeveel er overblijven.
     */
    public function releaseNewForms(Anamnesis $anamnesis, string $note): int
    {
        $anamnesis->gvlForms()->get()
            ->filter(fn (AnamnesisGvlForm $form) => $this->isNew($form))
            ->each(fn (AnamnesisGvlForm $form) => $this->detach($form, $note));

        return $anamnesis->gvlForms()->count();
    }

    /**
     * Bij een verwijderde lead mag er niets leegs in het portaal blijven staan. Wat de patient (deels) invulde
     * blijft bewaard. Een fout van de Forms-app houdt het verwijderen niet tegen.
     */
    public function releaseNewFormsOfDeletedLead(int $leadId): void
    {
        Anamnesis::where('lead_id', $leadId)->whereNull('sales_id')->whereNull('order_id')->get()
            ->each(function (Anamnesis $anamnesis) {
                try {
                    $this->releaseNewForms($anamnesis, 'lead verwijderd');
                } catch (Exception $e) {
                    Log::warning('GvlFormService: leeg formulier van verwijderde lead niet verwijderd', [
                        'anamnesis_id' => $anamnesis->id,
                        'error'        => $e->getMessage(),
                    ]);
                }
            });
    }

    /**
     * Verplaatst een formulier. Heeft het doel dit type al, dan blijft het als historisch formulier bewaard.
     */
    public function move(AnamnesisGvlForm $form, Anamnesis $target): void
    {
        if ($form->anamnesis_id === $target->id) {
            return;
        }

        DB::transaction(function () use ($form, $target) {
            $highest = AnamnesisGvlForm::where('anamnesis_id', $target->id)->where('gvl_form_type', $form->gvl_form_type)->max('duplicate_seq');

            $form->duplicate_seq = $highest === null ? 0 : $highest + 1;
            $form->anamnesis_id = $target->id;
            $form->save();
            $form->unsetRelation('anamnesis');
        });
    }

    /**
     * Verplaatst een nog niet ingevuld formulier van dezelfde patient naar deze anamnese.
     *
     * @throws GvlFormNotAllowedException
     */
    public function moveNewForm(AnamnesisGvlForm $form, Anamnesis $target): void
    {
        $type = $form->gvl_form_type;

        if (! $type->isGvlForm() || $target->person_id === null || $form->anamnesis?->person_id !== $target->person_id) {
            throw new GvlFormNotAllowedException('Dit formulier kan niet naar deze anamnese worden verplaatst.');
        }

        $this->locked($target->person_id, $type, function () use ($form, $target, $type) {
            $current = $form->fresh() ?? throw new GvlFormNotAllowedException('Dit formulier is al verwijderd.');

            if (! $this->isNew($current)) {
                throw new GvlFormNotAllowedException('De patiënt is al begonnen met invullen. Verplaatsen kan niet meer.');
            }

            if ($this->formsOfType($target, $type)->isNotEmpty()) {
                throw new GvlFormNotAllowedException("{$type->label()} staat al op deze anamnese.");
            }

            $this->move($current, $target);
        });
    }

    /**
     * Verwijdert een koppeling naar een formulier dat ook elders gekoppeld is; het formulier blijft bestaan.
     */
    public function removeSharedReference(AnamnesisGvlForm $form): void
    {
        if (! $this->hasOtherReferences($form)) {
            throw new GvlFormNotAllowedException('Dit is de enige koppeling naar dit formulier.');
        }

        DB::transaction(function () use ($form) {
            $form->auditNote = 'dubbele koppeling naar hetzelfde formulier';
            $form->delete();
        });
    }

    /**
     * Brengt alle formulieren van een anamnese over naar een andere.
     */
    public function moveAll(string $sourceAnamnesisId, Anamnesis $target): void
    {
        AnamnesisGvlForm::where('anamnesis_id', $sourceAnamnesisId)->get()
            ->each(function (AnamnesisGvlForm $form) use ($target) {
                if ($form->gvl_form_id && $target->gvlForms()->where('gvl_form_id', $form->gvl_form_id)->exists()) {
                    $this->removeSharedReference($form);

                    return;
                }

                $this->move($form, $target);
            });
    }

    /**
     * Voor samenvoegen: verwijdert lege formulieren die daarna dubbel zouden zijn. Aanroepen voor de
     * database-transactie, want verwijderen in de Forms-app is niet terug te draaien.
     *
     * @param  array<int, array<int, string>>  $groups  anamnese-ids die samen een anamnese worden
     * @param  array<int, string>  $openScope  alle anamnese-ids van de (samengevoegde) patient
     * @param  array<int, string>  $preferred  anamnese-ids waarvan een leeg formulier bij voorkeur blijft
     *
     * @throws GvlFormNotAllowedException als twee formulieren van hetzelfde type deels zijn ingevuld
     */
    public function removeRedundantBeforeMerge(array $groups, array $openScope = [], array $preferred = []): void
    {
        $remove = collect();

        foreach ($groups as $anamnesisIds) {
            AnamnesisGvlForm::whereIn('anamnesis_id', $anamnesisIds)->get()
                ->groupBy(fn (AnamnesisGvlForm $form) => $form->gvl_form_type->value)
                ->each(function (Collection $forms) use (&$remove, $preferred) {
                    $remove = $remove->concat($this->redundantNewForms($forms, $preferred));
                });
        }

        AnamnesisGvlForm::whereIn('anamnesis_id', $openScope)
            ->whereNotIn('id', $remove->pluck('id'))
            ->get()
            ->filter(fn (AnamnesisGvlForm $form) => $this->isOpen($form))
            ->groupBy(fn (AnamnesisGvlForm $form) => $form->gvl_form_type->value)
            ->each(function (Collection $forms) use (&$remove, $preferred) {
                $remove = $remove->concat($this->redundantNewForms($forms, $preferred));
            });

        $remove->unique('id')->each(fn (AnamnesisGvlForm $form) => $this->detach($form, 'dubbel bij samenvoegen'));
    }

    /**
     * Herberekent de unieke "open"-sleutel nadat anamneses van patient zijn gewisseld.
     */
    public function refreshOpenSlots(int $personId): void
    {
        $forms = AnamnesisGvlForm::query()
            ->whereHas('anamnesis', fn (Builder $query) => $query->where('person_id', $personId))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        if ($forms->isEmpty()) {
            return;
        }

        DB::transaction(function () use ($forms, $personId) {
            DB::table('anamnesis_gvl_forms')->whereIn('id', $forms->pluck('id'))->update(['open_slot' => null]);

            $forms->filter(fn (AnamnesisGvlForm $form) => $this->isOpen($form))
                ->unique(fn (AnamnesisGvlForm $form) => $form->gvl_form_type->value)
                ->each(fn (AnamnesisGvlForm $form) => DB::table('anamnesis_gvl_forms')
                    ->where('id', $form->id)
                    ->update(['open_slot' => $personId.':'.$form->gvl_form_type->value]));
        });
    }

    /**
     * Verwerkt een statusmelding van de Forms-app op alle koppelingen van het formulier.
     * Een voltooid formulier is alleen-lezen: een latere melding van een eerdere stap verandert het niet.
     *
     * @return int aantal gevonden koppelingen
     */
    public function updateStatus(string|int $formId, FormStatus $status): int
    {
        $forms = AnamnesisGvlForm::where('gvl_form_id', $formId)->get();

        DB::transaction(function () use ($forms, $status) {
            foreach ($forms as $form) {
                if ($form->gvl_form_status === FormStatus::Completed && $status !== FormStatus::Completed) {
                    continue;
                }

                // Stamp the first moment a form reaches "completed"; keep it stable afterwards.
                if ($status === FormStatus::Completed) {
                    $form->completed_at ??= now();
                }

                $form->gvl_form_status = $status;
                $form->save();
            }
        });

        if ($status === FormStatus::Completed && $forms->isNotEmpty()) {
            FetchGvlFormAnswers::dispatch((string) $formId)->afterCommit();
        }

        return $forms->count();
    }

    public function entityLabel(?Anamnesis $anamnesis): string
    {
        $named = fn (?string $name, int $id) => $name ? "{$name} (#{$id})" : "#{$id}";

        return match (true) {
            $anamnesis === null            => 'onbekend',
            // Soft-deleted dossier: de relatie is dan leeg.
            (bool) $anamnesis->order_id && ! $anamnesis->order => 'verwijderde order',
            (bool) $anamnesis->sales_id && ! $anamnesis->sales => "verwijderde sales #{$anamnesis->sales_id}",
            (bool) $anamnesis->lead_id && ! $anamnesis->lead   => "verwijderde lead #{$anamnesis->lead_id}",
            (bool) $anamnesis->order_id                        => 'order '.($anamnesis->order?->order_number ?: $anamnesis->order?->title ?: '#'.$anamnesis->order_id),
            (bool) $anamnesis->sales_id                        => 'sales '.$named($anamnesis->sales?->name, $anamnesis->sales_id),
            (bool) $anamnesis->lead_id                         => 'lead '.$named($anamnesis->lead?->name, $anamnesis->lead_id),
            default                                            => 'onbekend',
        };
    }

    public function entityUrl(?Anamnesis $anamnesis): ?string
    {
        if ($anamnesis === null) {
            return null;
        }

        $url = match (true) {
            (bool) $anamnesis->order_id && $anamnesis->order => route('admin.orders.view', $anamnesis->order_id).'#anamnese',
            (bool) $anamnesis->sales_id && $anamnesis->sales => route('admin.sales-leads.view', $anamnesis->sales_id).'#anamnese',
            (bool) $anamnesis->lead_id                       => LeadReference::viewUrl((int) $anamnesis->lead_id, '#anamnese'),
            default                                          => null,
        };

        return $url ?: null;
    }

    private function assertAllowed(Anamnesis $anamnesis, FormType $type): void
    {
        if ($reason = $this->blockReason($anamnesis, $type)) {
            throw new GvlFormNotAllowedException($reason);
        }
    }

    /**
     * Voorkomt dat twee gelijktijdige acties voor dezelfde patient en type elkaar kruisen.
     */
    private function locked(?int $personId, FormType $type, Closure $callback): mixed
    {
        $lock = Cache::lock('gvl-form:'.($personId ?? 'geen').':'.$type->value, 60);

        if (! $lock->get()) {
            throw new GvlFormNotAllowedException('Er loopt al een actie voor dit formulier. Probeer het zo opnieuw.');
        }

        try {
            return $callback();
        } finally {
            $lock->release();
        }
    }

    /**
     * Formulieren van dit type op de anamnese die meetellen (ingetrokken niet).
     *
     * @return Collection<int, AnamnesisGvlForm>
     */
    private function formsOfType(Anamnesis $anamnesis, FormType $type): Collection
    {
        return AnamnesisGvlForm::where('anamnesis_id', $anamnesis->id)->where('gvl_form_type', $type)->whereNull('withdrawn_at')->get();
    }

    private function highestDuplicateSeq(string|int $anamnesisId, FormType $type): int
    {
        return (int) AnamnesisGvlForm::where('anamnesis_id', $anamnesisId)->where('gvl_form_type', $type)->max('duplicate_seq');
    }

    private function deletePatientNotifications(AnamnesisGvlForm $form, ?Anamnesis $anamnesis): void
    {
        if (! $anamnesis?->person_id || ! $form->gvl_form_id) {
            return;
        }

        PatientNotification::where('reference_id', $form->gvl_form_id)
            ->whereIn('reference_type', [
                NotificationReferenceType::GVL_FORM,
                NotificationReferenceType::DIAGNOSIS_FORM,
            ])
            ->where('patient_id', $anamnesis->person_id)
            ->delete();
    }

    /**
     * @param  Collection<int, AnamnesisGvlForm>  $forms  formulieren van een type die naast elkaar komen te staan
     * @param  array<int, string>  $preferred
     * @return Collection<int, AnamnesisGvlForm>
     */
    private function redundantNewForms(Collection $forms, array $preferred): Collection
    {
        $forms = $forms->reject(fn (AnamnesisGvlForm $form) => $form->isWithdrawn());

        if ($forms->filter(fn (AnamnesisGvlForm $form) => $this->isOpen($form) && ! $this->isNew($form))->count() > 1) {
            throw new GvlFormNotAllowedException(
                "Samenvoegen kan niet: {$forms->first()->gvl_form_type->label()} wordt op twee plekken ingevuld."
            );
        }

        [$new, $used] = $forms->partition(fn (AnamnesisGvlForm $form) => $this->isNew($form));

        if ($used->isNotEmpty()) {
            return $new->values();
        }

        return $new
            ->sortByDesc(fn (AnamnesisGvlForm $form) => [in_array($form->anamnesis_id, $preferred, true), $form->id])
            ->skip(1)
            ->values();
    }

    private function hasOtherReferences(AnamnesisGvlForm $form): bool
    {
        return ! empty($form->gvl_form_id) && AnamnesisGvlForm::query()
            ->where('gvl_form_id', $form->gvl_form_id)
            ->where('id', '!=', $form->id)
            ->exists();
    }

    private function isNew(AnamnesisGvlForm $form): bool
    {
        return $form->gvl_form_status === null || $form->gvl_form_status === FormStatus::New;
    }

    private function isOpen(AnamnesisGvlForm $form): bool
    {
        return $form->gvl_form_status !== FormStatus::Completed && ! $form->isWithdrawn();
    }

    private function whereOpen(Builder $query): void
    {
        $query->whereNull('gvl_form_status')->orWhere('gvl_form_status', '!=', FormStatus::Completed->value);
    }

    /**
     * @return string|null toelichting voor de logregel
     */
    private function deletePortalForm(AnamnesisGvlForm $form): ?string
    {
        $result = $this->formService->deleteForm((int) $form->gvl_form_id);
        $status = $result['status'];
        $json = $result['response'];

        if ($status === 200) {
            return null;
        }

        if ($status === 404 && ($json['message'] ?? null) === 'Form request not found') {
            return 'formulier bestond niet meer in de Forms-app';
        }

        Log::warning('GvlFormService: Forms-app weigert verwijderen', [
            'gvl_form_record_id' => $form->id,
            'form_id'            => $form->gvl_form_id,
            'status'             => $status,
            'response_json'      => $json,
        ]);

        if ($status === 409) {
            $this->adoptPortalStatus($form, $json['status'] ?? null);

            throw new GvlFormNotAllowedException('De patiënt is dit formulier al aan het invullen; verwijderen kan niet. Trek het in.');
        }

        throw new Exception($json['message'] ?? 'GVL formulier verwijderen is mislukt.', (int) $status);
    }

    /**
     * Zelfde events als de webhook, zodat een gemiste voltooiing ook zijn controletaak krijgt.
     */
    private function adoptPortalStatus(AnamnesisGvlForm $form, ?string $status): void
    {
        if ($status === null || $status === FormStatus::New->value) {
            return;
        }

        $status = FormStatus::mapFrom($status);
        PatientFormStatusUpdatedEvent::dispatch($form->gvl_form_id, $status, $form->gvl_form_type);

        if ($status === FormStatus::Completed && $form->anamnesis?->person) {
            PatientFormCompletedEvent::dispatch($form->anamnesis->person, $form->gvl_form_id, $form->gvl_form_type);
        }
    }

    private function discardPortalForm(int $formId): void
    {
        try {
            $this->formService->deleteForm($formId);
        } catch (Throwable $exception) {
            // De Forms-app geeft bij een nieuwe poging hetzelfde open formulier terug.
            Log::error('GvlFormService: niet-gekoppeld formulier kon niet worden verwijderd', [
                'form_id' => $formId,
                'error'   => $exception->getMessage(),
            ]);
        }
    }

    /**
     * @return array{0: int, 1: string, 2: bool} formulier-id, link en of het formulier al bestond
     */
    private function requestPortalForm(Anamnesis $anamnesis, FormType $type): array
    {
        if (! $anamnesis->person) {
            throw new Exception('Anamnesis heeft geen gekoppelde persoon.');
        }

        $person = $anamnesis->person;

        $email = $person->findDefaultEmail();
        if (! $email) {
            throw new Exception('Persoon heeft geen e-mailadres.');
        }

        // A Herniapoli diagnose form is only allowed from a Herniapoli Sale — never lead/order.
        if ($type->isDiagnosisForm()
            && (! $anamnesis->sales_id || ! SalesLead::isHerniaPoli((int) $anamnesis->sales_id))) {
            throw new Exception('Een diagnoseformulier kan alleen vanuit een Herniapoli-Sale worden klaargezet.');
        }

        $birthday = $person->date_of_birth
            ? $person->date_of_birth->format('d-m-Y')
            : '01-01-1900';

        $firstName = $person->first_name ?? '';
        $lastName = $person->last_name ?? '';

        if (empty($firstName) && empty($lastName) && ! empty($person->name)) {
            $nameParts = explode(' ', $person->name, 2);
            $firstName = $nameParts[0] ?? '';
            $lastName = $nameParts[1] ?? $firstName;
        }

        $lastNameWithPrefix = trim(($person->lastname_prefix ? $person->lastname_prefix.' ' : '').$lastName);
        $maidenNameWithPrefix = trim(($person->married_name_prefix ? $person->married_name_prefix.' ' : '').($person->married_name ?? ''));

        $formData = [
            'user_crm_id'     => $person->id,
            'user_firstname'  => $firstName ?: '-',
            'user_lastname'   => $lastNameWithPrefix ?: '-',
            'user_maidenname' => $maidenNameWithPrefix ?: '--',
            'user_email'      => $email,
            'user_birthday'   => $birthday,
            'mri_research'    => 'Nee', // Default, can be updated later
            'ct_scan'         => 'Nee', // Default, can be updated later
            'form_type'       => $type->value,
        ];

        $url = $this->formService->buildApiUrl('/api/forms');
        $response = $this->formService->makeRequest('post', $url, ['url' => $url], $formData);
        $result = $this->formService->parseResponse($response, ['url' => $url], true);

        $context = [
            'anamnesis_id' => $anamnesis->id,
            'person_id'    => $person->id,
            'lead_id'      => $anamnesis->lead_id,
            'order_id'     => $anamnesis->order_id,
            'sales_id'     => $anamnesis->sales_id,
            'http_status'  => $result['status'],
            'response'     => $result['json'],
        ];

        if ($result['is_html'] || ! $response->successful()) {
            Log::error('GvlFormService: Forms API error', $context + [
                'is_html'       => $result['is_html'],
                'response_body' => $response->body(),
            ]);

            $json = $result['json'];

            throw new Exception(match (true) {
                (bool) $result['is_html'] => 'Forms API authentication failed: received HTML login page instead of JSON. Please check FORMS_API_KEY configuration.',
                isset($json['message'])   => 'Forms API fout: '.$json['message'],
                isset($json['errors'])    => 'Forms API fout: '.json_encode($json['errors']),
                ! $json                   => 'Forms API fout: API returned no response'.($result['status'] ? " (HTTP {$result['status']})" : ''),
                default                   => 'Forms API fout: Server Error (HTTP '.$result['status'].')',
            });
        }

        if (! isset($result['json']['data']['id'])) {
            Log::error('GvlFormService: Forms API response missing form ID', $context);

            throw new Exception('Forms API response mist formulier ID');
        }

        $formLink = $result['json']['form_url'] ?? throw new Exception('Missing form_url in API response');
        $formId = $this->formService->extractFormIdFromUrl($formLink)
            ?? throw new Exception('Forms API response mist formulier ID');

        return [$formId, $formLink, (bool) ($result['json']['existing'] ?? false)];
    }
}
