<?php

namespace App\Http\Requests;

use App\Models\LostReason;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class LostReasonRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user('user')?->isGlobalAdmin();
    }

    /**
     * Surrounding whitespace is already removed by the TrimStrings middleware.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'label' => ['bail', 'required', 'string', 'max:100', $this->uniqueLabel()],
            'code'  => ['prohibited'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'label.required'  => trans('admin::app.settings.lost_reasons.validation.label-required'),
            'label.max'       => trans('admin::app.settings.lost_reasons.validation.label-max'),
            'code.prohibited' => trans('admin::app.settings.lost_reasons.validation.code-prohibited'),
        ];
    }

    private function uniqueLabel(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $id = (int) $this->route('id');
            $label = mb_strtolower($value);

            // PHP comparison covers case on every driver; the query follows the database collation (unique index).
            $exists = LostReason::where('id', '!=', $id)->pluck('label')->contains(fn (string $other) => mb_strtolower($other) === $label)
                || LostReason::where('id', '!=', $id)->where('label', $value)->exists();

            if ($exists) {
                $fail(trans('admin::app.settings.lost_reasons.validation.label-unique'));
            }
        };
    }
}
