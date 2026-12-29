<?php

namespace App\Http\Requests\Admin;

use App\Models\DocumentType;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * "Document opvragen" on a sale (ticket PatientPortaal 15): a person of that sale, a document type and a deadline.
 * Only for users who may create activities and view sales.
 */
class StoreDocumentRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return bouncer()->hasPermission('activities.create') && bouncer()->hasPermission('sales-leads.view');
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'person_id'        => ['required', 'integer', Rule::exists('saleslead_persons', 'person_id')->where('saleslead_id', (int) $this->route('id'))],
            'document_type_id' => ['required', 'integer', Rule::exists('document_types', 'id')->where(
                fn (Builder $query) => $query->whereNull('key')->orWhere('key', '!=', DocumentType::KEY_TO_MIGRATE)
            )],
            'due_date'         => ['required', 'date_format:Y-m-d', 'after_or_equal:today', 'before_or_equal:2099-12-31'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'person_id.required'        => 'Kies een persoon.',
            'person_id.exists'          => 'Kies een persoon van deze sales.',
            'document_type_id.required' => 'Kies een documenttype.',
            'document_type_id.exists'   => 'Kies een geldig documenttype.',
            'due_date.required'         => 'Vul een uiterste datum in.',
            'due_date.date_format'      => 'Vul een geldige datum in.',
            'due_date.after_or_equal'   => 'Kies vandaag of een latere datum.',
            'due_date.before_or_equal'  => 'Vul een datum tot en met 31-12-2099 in.',
        ];
    }
}
