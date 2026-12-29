<?php

use App\Enums\Departments;
use App\Enums\EmailTemplateCode;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Mandates of the patient portal (ticket PatientPortaal 23): a patient gives one other portal user limited access to
 * one sale. The invitation is the first phase of the same record. Deploys only run migrations, so the mail template
 * is added here as well.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Address book of the patient (ticket PatientPortaal 24). A contact alone never gives access.
        Schema::create('patient_address_book_contacts', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('person_id');
            $table->foreign('person_id')->references('id')->on('persons')->cascadeOnDelete();
            $table->string('name');
            $table->string('email');
            $table->timestamps();
            $table->unique(['person_id', 'email'], 'patient_address_book_person_email_unique');
        });

        Schema::create('patient_mandates', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('person_id')->comment('Dossierhouder');
            $table->foreign('person_id')->references('id')->on('persons')->cascadeOnDelete();
            $table->foreignId('sales_lead_id')->constrained('salesleads')->cascadeOnDelete();
            $table->unsignedInteger('recipient_person_id')->nullable()->comment('Gemachtigde, pas na acceptatie');
            $table->foreign('recipient_person_id')->references('id')->on('persons')->nullOnDelete();
            $table->foreignId('address_book_contact_id')->nullable()->constrained('patient_address_book_contacts')->nullOnDelete();
            $table->string('recipient_name');
            $table->string('recipient_email');
            $table->text('purpose')->comment('Versleuteld');
            $table->json('permissions');
            $table->boolean('can_act')->default(false);
            $table->char('token_hash', 64)->unique();
            $table->dateTime('invitation_expires_at');
            $table->dateTime('valid_until');
            $table->dateTime('accepted_at')->nullable();
            $table->dateTime('declined_at')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->dateTime('revoked_at')->nullable();
            $table->timestamps();
            $table->index(['person_id', 'sales_lead_id']);
        });

        Schema::table('patient_messages', function (Blueprint $table) {
            $table->unsignedInteger('delegate_person_id')->nullable()->after('person_id')->comment('Gemachtigde die het bericht namens person_id stuurde');
            $table->foreign('delegate_person_id')->references('id')->on('persons')->nullOnDelete();
        });

        if (DB::table('email_templates')->where('code', EmailTemplateCode::PATIENT_MANDATE_INVITATION->value)->doesntExist()) {
            DB::table('email_templates')->insert([
                'name'        => 'Patiënt uitnodiging machtiging',
                'code'        => EmailTemplateCode::PATIENT_MANDATE_INVITATION->value,
                'type'        => 'patient',
                'language'    => 'nl',
                'departments' => json_encode(Departments::allValues()),
                'subject'     => 'Uitnodiging voor het patiëntportaal',
                'content'     => <<<'HTML'
<p>Beste {{ recipient_name }},</p>
<p>{{ holder_name }} nodigt u uit om mee te kijken in het patiëntportaal.</p>
<p><a href="{{ accept_url }}">Bekijk de uitnodiging</a></p>
<p>U logt in met uw eigen account en kiest daarna of u de uitnodiging accepteert. De link is <strong>{{ link_valid_days }} dagen</strong> geldig en alleen voor u bedoeld. Kent u de afzender niet? Dan kunt u deze e-mail negeren.</p>
<p>Met vriendelijke groet,<br>Privatescan / Herniapoli</p>
HTML,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('email_templates')->where('code', EmailTemplateCode::PATIENT_MANDATE_INVITATION->value)->delete();

        Schema::table('patient_messages', function (Blueprint $table) {
            $table->dropForeign(['delegate_person_id']);
            $table->dropColumn('delegate_person_id');
        });

        Schema::dropIfExists('patient_mandates');
        Schema::dropIfExists('patient_address_book_contacts');
    }
};
