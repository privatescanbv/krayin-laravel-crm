<?php

namespace App\Rules;

use App\Models\HealthInsurer;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A known, active health insurer. The insurer a person is already linked to stays allowed when it
 * has been deactivated since, so an unrelated edit keeps it.
 */
class ActiveHealthInsurer implements ValidationRule
{
    public function __construct(protected ?int $currentInsurerId = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }

        $id = filter_var($value, FILTER_VALIDATE_INT);
        $insurer = $id === false ? null : HealthInsurer::find($id);

        if ($insurer === null) {
            $fail(trans('admin::app.settings.health_insurers.validation.unknown'));

            return;
        }

        if (! $insurer->is_active && $insurer->id !== $this->currentInsurerId) {
            $fail(trans('admin::app.settings.health_insurers.validation.inactive'));
        }
    }
}
