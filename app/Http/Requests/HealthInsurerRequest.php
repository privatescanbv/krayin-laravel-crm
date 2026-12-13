<?php

namespace App\Http\Requests;

use App\Models\HealthInsurer;
use App\Support\Insurance\HealthInsurerStarterList;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class HealthInsurerRequest extends FormRequest
{
    public const PERMISSION = 'settings.health_insurers';

    public function authorize(): bool
    {
        return bouncer()->hasPermission(self::PERMISSION);
    }

    /**
     * Surrounding whitespace is already removed by the TrimStrings middleware.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['bail', 'required', 'string', 'max:100', $this->uniqueName()],
            'code' => ['prohibited'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required'   => trans('admin::app.settings.health_insurers.validation.name-required'),
            'name.max'        => trans('admin::app.settings.health_insurers.validation.name-max'),
            'code.prohibited' => trans('admin::app.settings.health_insurers.validation.code-prohibited'),
        ];
    }

    private function uniqueName(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $id = (int) $this->route('id');
            $name = HealthInsurerStarterList::normalize($value);

            // Compared in PHP: trimmed, whitespace collapsed and case insensitive on every database.
            $exists = HealthInsurer::where('id', '!=', $id)->pluck('name')
                ->contains(fn (string $other) => HealthInsurerStarterList::normalize($other) === $name);

            if ($exists) {
                $fail(trans('admin::app.settings.health_insurers.validation.name-unique'));
            }
        };
    }
}
