<?php

namespace Database\Factories;

use App\Models\PatientShare;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Webkul\Contact\Models\Person;

/**
 * An active share without documents; add rows to `documents` for what is shared.
 *
 * @extends Factory<PatientShare>
 */
class PatientShareFactory extends Factory
{
    protected $model = PatientShare::class;

    public function definition(): array
    {
        return [
            'person_id'       => Person::factory(),
            'recipient_name'  => 'Fictieve Ontvanger',
            'recipient_email' => $this->faker->unique()->safeEmail(),
            'purpose'         => 'Second opinion',
            'actions'         => [PatientShare::ACTION_VIEW, PatientShare::ACTION_DOWNLOAD],
            'token_hash'      => hash('sha256', Str::random(64)),
            'valid_until'     => now()->addDays(7),
            'confirmed_at'    => now(),
        ];
    }
}
