<?php

namespace Database\Factories;

use App\Enums\PatientEmailChangeStatus;
use App\Models\PatientEmailChangeRequest;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Webkul\Contact\Models\Person;

/**
 * A pending request with an unknown token; pass token_hash for a known one.
 *
 * @extends Factory<PatientEmailChangeRequest>
 */
class PatientEmailChangeRequestFactory extends Factory
{
    protected $model = PatientEmailChangeRequest::class;

    public function definition(): array
    {
        return [
            'person_id'  => Person::factory(),
            'new_email'  => $this->faker->unique()->safeEmail(),
            'token_hash' => hash('sha256', Str::random(64)),
            'status'     => PatientEmailChangeStatus::Pending,
            'expires_at' => now()->addHours(24),
        ];
    }

    public function syncFailed(string $oldEmail): static
    {
        return $this->state(['status' => PatientEmailChangeStatus::SyncFailed, 'old_email' => $oldEmail]);
    }
}
