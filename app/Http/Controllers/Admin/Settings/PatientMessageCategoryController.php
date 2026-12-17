<?php

namespace App\Http\Controllers\Admin\Settings;

use App\DataGrids\Settings\PatientMessageCategoryDataGrid;
use App\Repositories\PatientMessageCategoryRepository;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Chat categories of the patient portal. There is no delete route: a category is deactivated instead.
 */
class PatientMessageCategoryController extends SimpleEntityController
{
    public function __construct(protected PatientMessageCategoryRepository $patientMessageCategoryRepository)
    {
        parent::__construct($patientMessageCategoryRepository);

        $this->entityName = 'patient_message_category';
        $this->datagridClass = PatientMessageCategoryDataGrid::class;
        $this->indexView = 'adminc.patient_message_categories.index';
        $this->createView = 'adminc.patient_message_categories.create';
        $this->editView = 'adminc.patient_message_categories.edit';
        $this->indexRoute = 'admin.settings.patient_message_categories.index';
        $this->permissionPrefix = 'settings.patient_message_categories';
    }

    protected function validateStore(Request $request): void
    {
        $request->validate($this->rules());
    }

    protected function validateUpdate(Request $request, int $id): void
    {
        $request->validate($this->rules($id));
    }

    protected function transformPayload(array $payload, ?int $id = null): array
    {
        return [
            'name'       => $payload['name'],
            'is_active'  => (bool) ($payload['is_active'] ?? false),
            'sort_order' => (int) ($payload['sort_order'] ?? 0),
        ];
    }

    protected function getCreateSuccessMessage(): string
    {
        return trans('admin::app.settings.patient_message_categories.create-success');
    }

    protected function getUpdateSuccessMessage(): string
    {
        return trans('admin::app.settings.patient_message_categories.update-success');
    }

    protected function getDestroySuccessMessage(): string
    {
        return '';
    }

    protected function getDeleteFailedMessage(): string
    {
        return '';
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function rules(?int $id = null): array
    {
        return [
            'name'       => ['required', 'string', 'max:100', Rule::unique('patient_message_categories', 'name')->ignore($id)],
            'is_active'  => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
