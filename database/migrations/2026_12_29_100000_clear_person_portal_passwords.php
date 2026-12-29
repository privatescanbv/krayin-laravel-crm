<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The patient portal password lives only in Keycloak (ticket PatientPortaal 06); no code reads persons.password
 * any more. Empty every stored (encrypted or unreadable) value without decrypting it. Only the password column
 * changes, so updated_at and the log book stay as they are.
 *
 * Irreversible: the values are gone. The column stays for now and is dropped in a later ticket.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('persons')->whereNotNull('password')->update(['password' => null]);
    }

    public function down(): void
    {
        // Intentionally empty: cleared passwords cannot be restored.
    }
};
