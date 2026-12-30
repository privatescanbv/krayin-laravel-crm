<?php

use App\Enums\Departments;
use App\Enums\EmailTemplateCode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Mandates of the patient portal without a fixed end (ticket PatientPortaal 23, decisions of 29-12): `valid_until` is
 * optional and stored in UTC, and a column for the periodic reminder to the patient. Existing mandates keep their end:
 * the stored local times are converted to UTC. Deploys only run migrations, so the two new mail templates are added
 * here as well. Each step checks whether it already ran (MySQL cannot roll back DDL).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('patient_mandates', 'last_reminded_at')) {
            $this->convertValidUntil(config('app.timezone'), 'UTC');

            Schema::table('patient_mandates', function (Blueprint $table) {
                $table->dateTime('valid_until')->nullable()->comment('UTC; null: until revoked')->change();
                $table->dateTime('last_reminded_at')->nullable()->after('revoked_at')->comment('UTC; last reminder to the patient');
            });
        }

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

        if (Schema::hasColumn('patient_mandates', 'last_reminded_at')) {
            // The old schema needs an end: an open-ended mandate gets the old default of 12 months after its start.
            DB::table('patient_mandates')->whereNull('valid_until')->lazyById()->each(function (object $row) {
                DB::table('patient_mandates')->where('id', $row->id)->update([
                    'valid_until' => CarbonImmutable::parse($row->created_at, config('app.timezone'))->addMonths(12)->endOfDay()
                        ->utc()->format('Y-m-d H:i:s'),
                ]);
            });
            $this->convertValidUntil('UTC', config('app.timezone'));

            Schema::table('patient_mandates', function (Blueprint $table) {
                $table->dropColumn('last_reminded_at');
                $table->dateTime('valid_until')->nullable(false)->comment('')->change();
            });
        }
    }

    private function convertValidUntil(string $from, string $to): void
    {
        DB::table('patient_mandates')->whereNotNull('valid_until')->lazyById()->each(function (object $row) use ($from, $to) {
            DB::table('patient_mandates')->where('id', $row->id)->update([
                'valid_until' => CarbonImmutable::parse($row->valid_until, $from)->setTimezone($to)->format('Y-m-d H:i:s'),
            ]);
        });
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
                'name'    => 'Patiënt uitnodiging machtiging met nieuw account',
                'code'    => EmailTemplateCode::PATIENT_MANDATE_INVITATION_NEW_ACCOUNT->value,
                'subject' => 'Uitnodiging voor het patiëntportaal',
                'content' => <<<'HTML'
<p>Beste {{ recipient_name }},</p>
<p>{{ holder_name }} nodigt u uit om mee te kijken in het patiëntportaal. Daarvoor hebben we een account voor u aangemaakt.</p>
<p>1. <a href="{{ activation_url }}">Activeer uw account</a> en kies een wachtwoord.</p>
<p>2. <a href="{{ accept_url }}">Bekijk de uitnodiging</a> en kies of u die accepteert.</p>
<p>U ziet pas iets als u de uitnodiging accepteert. De uitnodiging is <strong>{{ link_valid_days }} dagen</strong> geldig en alleen voor u bedoeld. Kent u de afzender niet? Dan kunt u deze e-mail negeren.</p>
<p>Met vriendelijke groet,<br>Privatescan / Herniapoli</p>
HTML,
            ],
            [
                'name'    => 'Patiënt herinnering machtiging',
                'code'    => EmailTemplateCode::PATIENT_MANDATE_REMINDER->value,
                'subject' => 'Herinnering: wie kan meekijken in uw patiëntportaal',
                'content' => <<<'HTML'
<p>Beste {{ holder_name }},</p>
<p>{{ recipient_name }} kan sinds {{ since }} met uw machtiging meekijken in het patiëntportaal.</p>
<p>Is dat nog steeds de bedoeling? Dan hoeft u niets te doen. Wilt u dat niet meer? <a href="{{ portal_url }}">Trek de machtiging in</a>.</p>
<p>Met vriendelijke groet,<br>Privatescan / Herniapoli</p>
HTML,
            ],
        ];
    }
};
