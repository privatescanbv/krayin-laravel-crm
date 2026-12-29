<?php

namespace App\Services\PatientPortal;

use App\Enums\FormStatus;
use App\Enums\FormType;
use App\Models\AnamnesisGvlForm;
use App\Models\SalesLead;
use App\Support\PatientPortal\SaleLink;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Webkul\Contact\Models\Person;

/**
 * The forms of a patient for the portal (ticket PatientPortaal 14), from the CRM without a call to Forms:
 * the status follows Forms via the webhook, the Forms callback and the hourly sync.
 *
 * Shown: every form of the patient with a Forms id and a portal type, also older submitted and diagnosis forms.
 * Never a withdrawn form or the legacy lead diagnosis form (herniapoli). Which form goes to the clinic is the
 * resolver rule (AnamnesisGvlFormResolver), not this list.
 *
 * Sale of a form: the sale of its anamnesis or of the order of its anamnesis. A form on the lead counts for every
 * sale of that lead; without a sale filter it shows the sale only when the lead has exactly one of the patient.
 */
class PatientFormListService
{
    private const STATUS_LABELS = [
        'open'        => 'Nog invullen',
        'in_progress' => 'Bezig',
        'submitted'   => 'Verzonden',
    ];

    /**
     * @return Collection<int, array<string, mixed>> newest first, forms still to fill in before submitted ones
     */
    public function forPerson(Person $person, ?int $saleId = null, ?string $status = null): Collection
    {
        $sales = SalesLead::query()->forPerson($person)->with(['department', 'lead.department'])->get()->keyBy('id');

        $filterSale = null;
        if ($saleId !== null) {
            $filterSale = $sales->get($saleId);

            if ($filterSale === null) {
                return collect();
            }
        }

        $salesByLead = $sales->filter(fn (SalesLead $sale) => $sale->lead_id !== null)->groupBy('lead_id');

        return $this->formsQuery($person)
            ->get()
            ->groupBy('gvl_form_id')
            ->map(function (Collection $references) use ($filterSale, $sales, $salesByLead) {
                $sale = $filterSale !== null
                    ? ($references->contains(fn (AnamnesisGvlForm $form) => $this->belongsToSale($form, $filterSale)) ? $filterSale : false)
                    : $this->saleOf($references, $sales, $salesByLead);

                return $sale === false ? null : $this->item($references, $sale);
            })
            ->filter()
            ->when($status !== null, fn (Collection $items) => $items->filter(
                fn (array $item) => ($item['status']['id'] === 'submitted') === ($status === 'submitted')
            ))
            ->sortBy([
                fn (array $a, array $b) => ($a['status']['id'] === 'submitted') <=> ($b['status']['id'] === 'submitted'),
                fn (array $a, array $b) => $b['_sort'] <=> $a['_sort'],
            ])
            ->map(fn (array $item) => collect($item)->except('_sort')->all())
            ->values();
    }

    /**
     * @return Builder<AnamnesisGvlForm>
     */
    private function formsQuery(Person $person): Builder
    {
        return AnamnesisGvlForm::query()
            ->whereHas('anamnesis', fn (Builder $query) => $query->where('person_id', $person->id))
            ->whereNotNull('gvl_form_id')
            ->where('gvl_form_id', '!=', '')
            ->whereNull('withdrawn_at')
            // Rows from before the type column are GVL forms (same default as the model and the sync).
            ->where(fn (Builder $query) => $query
                ->whereIn('gvl_form_type', FormType::patientPortalValues())
                ->orWhereNull('gvl_form_type'))
            ->with(['anamnesis.order', 'anamnesis.sales'])
            ->orderByDesc('id');
    }

    private function belongsToSale(AnamnesisGvlForm $form, SalesLead $sale): bool
    {
        $anamnesis = $form->anamnesis;

        return (int) $anamnesis->sales_id === $sale->id
            || ($anamnesis->order_id !== null && (int) $anamnesis->order?->sales_lead_id === $sale->id)
            || ($anamnesis->sales_id === null && $anamnesis->order_id === null
                && $anamnesis->lead_id !== null && (int) $anamnesis->lead_id === (int) $sale->lead_id);
    }

    /**
     * The reference on an order wins, then the one on a sale, then the one on a lead. Only sales of the patient.
     *
     * @param  Collection<int, AnamnesisGvlForm>  $references
     * @param  Collection<int, SalesLead>  $sales  sales of the patient by id
     * @param  Collection<int|string, Collection<int, SalesLead>>  $salesByLead
     */
    private function saleOf(Collection $references, Collection $sales, Collection $salesByLead): ?SalesLead
    {
        foreach ($this->byLevel($references) as $form) {
            $anamnesis = $form->anamnesis;

            if ($anamnesis->order_id !== null) {
                $saleId = $anamnesis->order?->sales_lead_id;
            } elseif ($anamnesis->sales_id !== null) {
                $saleId = $anamnesis->sales_id;
            } else {
                $leadSales = $salesByLead->get($anamnesis->lead_id, collect());
                $saleId = $leadSales->count() === 1 ? $leadSales->first()->id : null;
            }

            $sale = $saleId !== null ? $sales->get((int) $saleId) : null;

            if ($sale !== null) {
                return $sale;
            }
        }

        return null;
    }

    /**
     * @param  Collection<int, AnamnesisGvlForm>  $references
     * @return Collection<int, AnamnesisGvlForm>
     */
    private function byLevel(Collection $references): Collection
    {
        return $references->sortBy(fn (AnamnesisGvlForm $form) => $form->anamnesis->order_id !== null ? 0 : ($form->anamnesis->sales_id !== null ? 1 : 2))->values();
    }

    /**
     * @param  Collection<int, AnamnesisGvlForm>  $references  all CRM references of one Forms form
     * @return array<string, mixed>
     */
    private function item(Collection $references, ?SalesLead $sale): array
    {
        $form = $this->byLevel($references)->first();
        $type = $form->gvl_form_type ?? FormType::PrivateScan;
        $completed = $references->first(fn (AnamnesisGvlForm $reference) => $reference->gvl_form_status === FormStatus::Completed);
        $status = match (true) {
            $completed !== null                                                    => 'submitted',
            in_array($form->gvl_form_status, [null, FormStatus::New], true)        => 'open',
            default                                                                => 'in_progress',
        };
        $deadline = $references->map(fn (AnamnesisGvlForm $reference) => $reference->deadline_at)->filter()->first();

        return [
            'id'                => (string) $form->gvl_form_id,
            'type'              => ['id' => $this->typeId($type), 'label' => $this->typeLabel($type)],
            'title'             => $this->title($type),
            'status'            => ['id' => $status, 'label' => self::STATUS_LABELS[$status]],
            'sale'              => SaleLink::of($sale),
            'deadline_at'       => $this->iso($deadline),
            'estimated_minutes' => null,
            'open_url'          => $status === 'submitted' ? null : $form->gvl_form_link,
            'submitted_at'      => $status === 'submitted' ? $this->iso($completed->completed_at) : null,
            '_sort'             => (int) $references->max('id'),
        ];
    }

    private function iso(?CarbonInterface $moment): ?string
    {
        return $moment?->copy()->setTimezone(config('app.timezone'))->toIso8601String();
    }

    private function typeId(FormType $type): string
    {
        return match (true) {
            $type === FormType::HerniaNarcoseForm => 'narcose',
            $type->isDiagnosisForm()              => 'diagnosis',
            default                               => 'gvl',
        };
    }

    private function typeLabel(FormType $type): string
    {
        return match ($this->typeId($type)) {
            'narcose'   => 'Narcosevragenlijst',
            'diagnosis' => 'Diagnosevragenlijst',
            default     => 'Gezondheidsvragenlijst',
        };
    }

    private function title(FormType $type): string
    {
        return match ($type) {
            FormType::HerniaNarcoseForm  => 'Narcosevragenlijst',
            FormType::HerniaBackPainForm => 'Vragenlijst lage rugpijn',
            FormType::HerniaNeckPainForm => 'Vragenlijst nekpijn',
            default                      => 'Gezondheidsvragenlijst',
        };
    }
}
