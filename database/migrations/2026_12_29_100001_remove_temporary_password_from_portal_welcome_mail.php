<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The welcome mail no longer gets a temporary password (ticket PatientPortaal 06): the patient sets their own
 * via the password-setup link. Deploys only run migrations, so remove the paragraph with the temporary password
 * from every template that still has it; other edits to the templates survive.
 *
 * Irreversible: the mail cannot show a password the CRM no longer has.
 */
return new class extends Migration
{
    private const REPLACEMENT = '<p>De eerste keer stelt u via de link in deze e-mail zelf een wachtwoord in.</p>';

    public function up(): void
    {
        $templates = DB::table('email_templates')
            ->where('content', 'like', '%temporaryPassword%')
            ->get(['id', 'content']);

        foreach ($templates as $template) {
            $content = preg_replace('#<p\b[^>]*>(?:(?!</p>).)*temporaryPassword(?:(?!</p>).)*</p>#si', self::REPLACEMENT, $template->content);
            $content = preg_replace('#\{\{\s*\$?temporaryPassword\s*\}\}#', '', (string) $content);

            DB::table('email_templates')->where('id', $template->id)->update(['content' => $content]);
        }
    }

    public function down(): void
    {
        // Intentionally empty: there is no temporary password to put back.
    }
};
