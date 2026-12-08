<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Deploys only run migrations. The portal forgot-password mails said "1 uur" while the link validity is
 * configured in the portal; only that fragment is replaced, so other edits to the templates survive.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->replace('<strong>1 uur</strong>', '<strong>{{ link_valid_hours }} uur</strong>');
    }

    public function down(): void
    {
        $this->replace('<strong>{{ link_valid_hours }} uur</strong>', '<strong>1 uur</strong>');
    }

    private function replace(string $search, string $replacement): void
    {
        $templates = DB::table('email_templates')
            ->whereIn('code', ['patient-forgot-password', 'clinic-forgot-password'])
            ->get(['id', 'content']);

        foreach ($templates as $template) {
            DB::table('email_templates')
                ->where('id', $template->id)
                ->update(['content' => str_replace($search, $replacement, $template->content)]);
        }
    }
};
