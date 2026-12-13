<?php

namespace App\Actions\HealthInsurers;

use App\Models\HealthInsurer;
use App\Services\Insurance\InsuranceAuditLogger;
use App\Support\Insurance\HealthInsurerStarterList;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Adds, renames, deactivates and reactivates a health insurer and writes the audit record (level 2)
 * in the same transaction. Insurers are never deleted.
 */
class SaveHealthInsurerAction
{
    public function __construct(protected InsuranceAuditLogger $auditLogger) {}

    public function create(string $name): HealthInsurer
    {
        try {
            return DB::transaction(function () use ($name) {
                $insurer = HealthInsurer::create([
                    'code'      => $this->uniqueCode($name),
                    'name'      => $name,
                    'is_active' => true,
                ]);

                $this->auditLogger->record(InsuranceAuditLogger::ACTION_CREATED, InsuranceAuditLogger::SUBJECT_INSURER, $insurer->id, ['name'], [
                    'new_name' => $name,
                ]);

                return $insurer;
            });
        } catch (UniqueConstraintViolationException) {
            throw $this->duplicateName();
        }
    }

    public function rename(HealthInsurer $insurer, string $name): HealthInsurer
    {
        if ($insurer->name === $name) {
            return $insurer;
        }

        try {
            return DB::transaction(function () use ($insurer, $name) {
                $oldName = $insurer->name;

                $insurer->update(['name' => $name]);

                $this->auditLogger->record(InsuranceAuditLogger::ACTION_UPDATED, InsuranceAuditLogger::SUBJECT_INSURER, $insurer->id, ['name'], [
                    'old_name' => $oldName,
                    'new_name' => $name,
                ]);

                return $insurer;
            });
        } catch (UniqueConstraintViolationException) {
            throw $this->duplicateName();
        }
    }

    public function setActive(HealthInsurer $insurer, bool $active): HealthInsurer
    {
        if ($insurer->is_active === $active) {
            return $insurer;
        }

        return DB::transaction(function () use ($insurer, $active) {
            $insurer->update(['is_active' => $active]);

            $this->auditLogger->record(InsuranceAuditLogger::ACTION_UPDATED, InsuranceAuditLogger::SUBJECT_INSURER, $insurer->id, ['is_active'], [
                'name'      => $insurer->name,
                'is_active' => $active,
            ]);

            return $insurer;
        });
    }

    private function duplicateName(): ValidationException
    {
        return ValidationException::withMessages([
            'name' => trans('admin::app.settings.health_insurers.validation.name-unique'),
        ]);
    }

    private function uniqueCode(string $name): string
    {
        $base = HealthInsurerStarterList::code($name) ?: 'zorgverzekeraar';
        $taken = HealthInsurer::pluck('code')->map(fn (string $code) => mb_strtolower($code));
        $code = $base;

        for ($suffix = 2; $taken->contains($code); $suffix++) {
            $code = $base.'_'.$suffix;
        }

        return $code;
    }
}
