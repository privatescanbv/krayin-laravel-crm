<?php

namespace Database\Factories;

use App\Models\PatientMandate;
use App\Models\SalesLead;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Webkul\Contact\Models\Person;

/**
 * An open invitation; use active() for an accepted mandate.
 *
 * @extends Factory<PatientMandate>
 */
class PatientMandateFactory extends Factory
{
    protected $model = PatientMandate::class;

    public function definition(): array
    {
        return [
            'person_id'             => Person::factory(),
            'sales_lead_id'         => SalesLead::factory(),
            'recipient_name'        => 'Fictieve Gemachtigde',
            'recipient_email'       => $this->faker->unique()->safeEmail(),
            'purpose'               => 'Meekijken',
            'permissions'           => ['dossier', 'documents', 'messages'],
            'can_act'               => false,
            'token_hash'            => hash('sha256', Str::random(64)),
            'invitation_expires_at' => now()->addDays(7),
            // Until revoked, the default since the decisions of 29-12.
            'valid_until'           => null,
        ];
    }

    public function active(Person $recipient): static
    {
        return $this->state(['recipient_person_id' => $recipient->id, 'accepted_at' => now()]);
    }
}
