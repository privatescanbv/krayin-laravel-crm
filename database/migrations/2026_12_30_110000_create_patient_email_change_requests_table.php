<?php

use App\Enums\Departments;
use App\Enums\EmailTemplateCode;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Requests to change the login address of the patient portal account (ticket PatientPortaal 30). The token is stored
 * only as sha256 hash; times are UTC. The logbook (activities) refers to a request by id only, so it does not depend
 * on these rows. Deploys only run migrations, so the two mail templates are added here as well.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patient_email_change_requests', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('person_id');
            $table->foreign('person_id')->references('id')->on('persons')->cascadeOnDelete();
            $table->string('new_email');
            $table->string('old_email')->nullable()->comment('Loginadres vóór de wijziging, gezet bij bevestigen');
            $table->char('token_hash', 64)->unique();
            $table->string('status', 20)->comment('pending, completed, cancelled, expired, superseded, sync_failed');
            $table->dateTime('expires_at');
            $table->dateTime('completed_at')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->timestamps();
            $table->index(['person_id', 'status'], 'patient_email_change_person_status_index');
        });

        foreach ($this->templates() as $template) {
            if (DB::table('email_templates')->where('code', $template['code'])->doesntExist()) {
                DB::table('email_templates')->insert($template + [
                    'type'        => 'patient',
                    'language'    => 'nl',
                    'departments' => json_encode(Departments::allValues()),
                    'created_at'  => now(),
                    'updated_at'  => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        DB::table('email_templates')->whereIn('code', array_column($this->templates(), 'code'))->delete();

        Schema::dropIfExists('patient_email_change_requests');
    }

    /**
     * Same text as in the EmailTemplateSeeder.
     *
     * @return list<array{name: string, code: string, subject: string, content: string}>
     */
    private function templates(): array
    {
        return [
            [
                'name'    => 'Patiënt e-mailadres bevestigen',
                'code'    => EmailTemplateCode::PATIENT_EMAIL_CHANGE_CONFIRMATION->value,
                'subject' => 'Bevestig uw nieuwe e-mailadres voor het patiëntportaal',
                'content' => <<<'HTML'
<p>Beste {{ person_name }},</p>
<p>U wilt dit e-mailadres gebruiken om in te loggen op het patiëntportaal.</p>
<p><a href="{{ verify_url }}">Bevestig uw nieuwe e-mailadres</a></p>
<p>De link is <strong>{{ link_valid_hours }} uur</strong> geldig. Tot u bevestigt, logt u in met uw huidige e-mailadres. Hebt u dit niet zelf gevraagd? Dan kunt u deze e-mail negeren.</p>
<p>Met vriendelijke groet,<br>Privatescan / Herniapoli</p>
HTML,
            ],
            [
                'name'    => 'Patiënt e-mailadres gewijzigd',
                'code'    => EmailTemplateCode::PATIENT_EMAIL_CHANGED_NOTICE->value,
                'subject' => 'Uw e-mailadres voor het patiëntportaal is gewijzigd',
                'content' => <<<'HTML'
<p>Beste {{ person_name }},</p>
<p>Het e-mailadres waarmee u inlogt op het patiëntportaal is gewijzigd. U logt voortaan in met het nieuwe adres; dit adres gebruiken we daarvoor niet meer.</p>
<p>Hebt u dit niet zelf gedaan? Neem dan direct contact met ons op.</p>
<p>Met vriendelijke groet,<br>Privatescan / Herniapoli</p>
HTML,
            ],
        ];
    }
};
