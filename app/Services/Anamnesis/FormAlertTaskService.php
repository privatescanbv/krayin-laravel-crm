<?php

namespace App\Services\Anamnesis;

use App\Enums\ActivityStatus;
use App\Enums\ActivityType;
use App\Models\Anamnesis;
use App\Models\AnamnesisGvlForm;
use App\Models\Department;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Webkul\Activity\Models\Activity;

/**
 * Turns an alert of the Forms app on a form into a task for the department (FORM-006, ticket PatientPortaal 14).
 *
 * - On the sale of the form (via the anamnesis or its order), otherwise on the lead, otherwise on the order.
 * - Once per form and alert key: the unique `activities.idempotency_key` refuses a second task, also when Forms
 *   sends the same alert twice at the same moment.
 * - The alert key, title and message of Forms can describe an answer (health data): none of them is stored.
 *   The task has a fixed title and text; the reason is in the form, behind `additional.form_url`.
 */
class FormAlertTaskService
{
    public const SOURCE = 'forms-alert';

    /**
     * @return array{task: Activity, created: bool}|null null when the CRM does not know the form
     */
    public function raise(string $formId, string $alertKey): ?array
    {
        $forms = AnamnesisGvlForm::query()
            ->where('gvl_form_id', $formId)
            ->with(['anamnesis.sales.lead', 'anamnesis.order.salesLead', 'anamnesis.lead'])
            ->get();

        if ($forms->isEmpty()) {
            return null;
        }

        $key = $this->idempotencyKey($formId, $alertKey);

        if ($existing = Activity::query()->where('idempotency_key', $key)->first()) {
            return ['task' => $existing, 'created' => false];
        }

        try {
            // Outside a surrounding transaction on purpose: after a refused insert the lookup below must see the
            // task the other request committed (MySQL REPEATABLE READ would otherwise read an older snapshot).
            $task = DB::transaction(fn () => $this->createTask($formId, $forms, $key));
        } catch (UniqueConstraintViolationException) {
            return ['task' => Activity::query()->where('idempotency_key', $key)->firstOrFail(), 'created' => false];
        }

        return ['task' => $task, 'created' => true];
    }

    /**
     * Keyed hash, so the stored value does not reveal a guessable alert key.
     */
    public function idempotencyKey(string $formId, #[\SensitiveParameter] string $alertKey): string
    {
        return hash_hmac('sha256', self::SOURCE."\0{$formId}\0{$alertKey}", (string) config('app.key'));
    }

    /**
     * @param  Collection<int, AnamnesisGvlForm>  $forms
     */
    private function createTask(string $formId, Collection $forms, string $key): Activity
    {
        $form = $forms->first(fn (AnamnesisGvlForm $form) => ! $form->isWithdrawn()) ?? $forms->first();
        $anamnesis = $this->preferredAnamnesis($forms) ?? $form->anamnesis;
        $typeLabel = $form->gvl_form_type?->label() ?? 'formulier';

        $task = new Activity;
        $task->forceFill(array_merge($this->target($anamnesis), [
            'type'            => ActivityType::TASK,
            'title'           => "Formuliermelding {$typeLabel} controleren",
            'comment'         => 'Forms meldt een antwoord dat aandacht vraagt. De reden staat in het formulier.',
            'schedule_from'   => now(),
            'schedule_to'     => now(),
            'is_done'         => 0,
            'status'          => ActivityStatus::ACTIVE,
            'user_id'         => null,
            'idempotency_key' => $key,
            'additional'      => [
                'source'        => self::SOURCE,
                'form_id'       => $formId,
                'form_url'      => rtrim((string) config('services.portal.patient.web_url'), '/').'/patient/forms/'.$formId.'/step/1',
                'gvl_form_type' => $form->gvl_form_type?->value,
                'actor'         => ['type' => 'api-client', 'name' => 'forms'],
            ],
        ]));
        $task->save();

        return $task;
    }

    /**
     * The reference with a sale wins: order level, then sales level, then lead level. Withdrawn references last.
     *
     * @param  Collection<int, AnamnesisGvlForm>  $forms
     */
    private function preferredAnamnesis(Collection $forms): ?Anamnesis
    {
        return $forms
            ->filter(fn (AnamnesisGvlForm $form) => $form->anamnesis !== null)
            ->sortBy(fn (AnamnesisGvlForm $form) => [
                $form->isWithdrawn() ? 1 : 0,
                $form->anamnesis->order_id ? 0 : ($form->anamnesis->sales_id ? 1 : 2),
            ])
            ->first()?->anamnesis;
    }

    /**
     * @return array<string, int|null>
     */
    private function target(?Anamnesis $anamnesis): array
    {
        $sale = $anamnesis?->order?->salesLead ?? $anamnesis?->sales;

        if ($sale !== null) {
            $department = $sale->getDepartment();

            return [
                'sales_lead_id' => $sale->id,
                'group_id'      => match (true) {
                    $department !== null => Department::getGroupIdForDepartmentId($department->id),
                    $sale->lead !== null => Department::getGroupIdForLead($sale->lead),
                    default              => Department::getGroupIdForDepartmentId(Department::findPrivateScanId()),
                },
            ];
        }

        if ($anamnesis?->lead !== null) {
            return ['lead_id' => $anamnesis->lead->id, 'group_id' => Department::getGroupIdForLead($anamnesis->lead)];
        }

        if ($anamnesis?->order !== null) {
            return [
                'order_id' => $anamnesis->order->id,
                'group_id' => Department::getGroupIdForDepartmentId($anamnesis->order->getPipelineDepartment()->id),
            ];
        }

        return [
            'person_id' => $anamnesis?->person_id,
            'group_id'  => Department::getGroupIdForDepartmentId(Department::findPrivateScanId()),
        ];
    }
}
