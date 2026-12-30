<?php

use App\Enums\Departments;
use App\Enums\EmailTemplateCode;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Shares of the patient portal (ticket PatientPortaal 26): a patient shares single published documents with a
 * self-chosen recipient, who opens them with a link and a one-time code, without an account. Link token, code and
 * access token are stored only as hash; times are UTC. The documents keep the file id without a foreign key, so a
 * share (and its logbook records) stays when a file is deleted. Deploys only run migrations, so the mail template is
 * added here as well.
 */
return new class extends Migration
{
    /** Same text as in the EmailTemplateSeeder. Neutral: no title, type, number of documents or medical text. */
    private const SUBJECT = 'Er is iets met u gedeeld via het patiëntportaal';

    private const CONTENT = <<<'HTML'
<p>Beste {{ recipient_name }},</p>
<p>{{ holder_name }} heeft via het patiëntportaal iets met u gedeeld.</p>
<p><a href="{{ open_url }}">Bekijk wat er met u is gedeeld</a></p>
<p>Na het openen van de link ontvangt u een code op dit e-mailadres. De link werkt tot en met {{ valid_until }} en is alleen voor u bedoeld. Kent u de afzender niet? Dan kunt u deze e-mail negeren.</p>
<p>Met vriendelijke groet,<br>Privatescan / Herniapoli</p>
HTML;

    public function up(): void
    {
        Schema::create('patient_shares', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('person_id')->comment('Patiënt die deelt');
            $table->foreign('person_id')->references('id')->on('persons')->cascadeOnDelete();
            $table->foreignId('address_book_contact_id')->nullable()->constrained('patient_address_book_contacts')->nullOnDelete();
            $table->string('recipient_name');
            $table->string('recipient_email');
            $table->text('purpose')->nullable()->comment('Versleuteld');
            $table->json('actions');
            $table->char('token_hash', 64)->unique();
            $table->dateTime('valid_until');
            $table->dateTime('confirmed_at');
            $table->dateTime('revoked_at')->nullable();
            $table->string('code_hash')->nullable();
            $table->dateTime('code_expires_at')->nullable();
            $table->unsignedTinyInteger('code_failed_attempts')->default(0);
            $table->char('access_token_hash', 64)->nullable()->unique();
            $table->dateTime('access_expires_at')->nullable();
            $table->timestamps();
            $table->index(['person_id', 'recipient_email'], 'patient_shares_person_recipient_index');
        });

        Schema::create('patient_share_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_share_id')->constrained('patient_shares')->cascadeOnDelete();
            $table->unsignedInteger('activity_file_id')->comment('Gedeelde versie; geen FK, de share blijft na verwijderen');
            $table->unsignedInteger('activity_id');
            $table->unsignedBigInteger('sales_lead_id')->nullable()->comment('Sale bij het delen, voor het filter');
            $table->unique(['patient_share_id', 'activity_file_id'], 'patient_share_documents_share_file_unique');
            $table->index('activity_file_id');
            $table->index('sales_lead_id');
        });

        if (DB::table('email_templates')->where('code', EmailTemplateCode::PATIENT_SHARE_INVITATION->value)->doesntExist()) {
            DB::table('email_templates')->insert([
                'name'        => 'Patiënt documenten gedeeld',
                'code'        => EmailTemplateCode::PATIENT_SHARE_INVITATION->value,
                'type'        => 'patient',
                'language'    => 'nl',
                'departments' => json_encode(Departments::allValues()),
                'subject'     => self::SUBJECT,
                'content'     => self::CONTENT,
                'created_at'  => now(),
                'updated_at'  => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('email_templates')->where('code', EmailTemplateCode::PATIENT_SHARE_INVITATION->value)->delete();

        Schema::dropIfExists('patient_share_documents');
        Schema::dropIfExists('patient_shares');
    }
};
