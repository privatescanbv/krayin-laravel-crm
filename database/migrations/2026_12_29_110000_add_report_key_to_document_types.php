<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Ticket PatientPortaal 20: "Verslagen" becomes a system type (key `report`), so the sale timeline recognises a
 * report by key and not by name. Side effect: the type can no longer be deleted (DocumentType::isSystemType()).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('document_types')->where('key', 'report')->exists()) {
            return;
        }

        $updated = DB::table('document_types')
            ->where('name', 'Verslagen')
            ->whereNull('key')
            ->update(['key' => 'report']);

        if ($updated > 0 || DB::table('document_types')->where('name', 'Verslagen')->exists()) {
            return;
        }

        DB::table('document_types')->insert([
            'key'                    => 'report',
            'name'                   => 'Verslagen',
            'show_in_clinic_portal'  => true,
            'show_in_patient_portal' => true,
            'sort_order'             => (int) DB::table('document_types')->max('sort_order') + 1,
            'created_at'             => now(),
            'updated_at'             => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('document_types')->where('key', 'report')->update(['key' => null]);
    }
};
