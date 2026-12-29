<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Audit records without an entity foreign key keep their subject in `additional.subject_type` / `subject_id`
 * (CLAUDE.md, Audit en logboek). The access history of the patient portal (ticket PatientPortaal 25) looks up the
 * views by delegates of one patient that way; this generated column ("person:123") makes that an index lookup instead
 * of a scan over every system activity. Virtual: nothing is written, existing rows get the value at once. On MySQL
 * adding a virtual column and a secondary index on it runs online.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('activities', 'audit_subject')) {
            $expression = DB::connection()->getDriverName() === 'sqlite'
                ? "CASE WHEN json_valid(additional) THEN json_extract(additional, '$.subject_type') || ':' || json_extract(additional, '$.subject_id') END"
                : "concat(json_unquote(json_extract(additional, '$.subject_type')), ':', json_unquote(json_extract(additional, '$.subject_id')))";

            Schema::table('activities', function (Blueprint $table) use ($expression) {
                $table->string('audit_subject', 64)->nullable()->virtualAs($expression);
            });
        }

        if (! Schema::hasIndex('activities', 'activities_audit_subject_idx')) {
            Schema::table('activities', function (Blueprint $table) {
                $table->index('audit_subject', 'activities_audit_subject_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasIndex('activities', 'activities_audit_subject_idx')) {
            Schema::table('activities', function (Blueprint $table) {
                $table->dropIndex('activities_audit_subject_idx');
            });
        }

        if (Schema::hasColumn('activities', 'audit_subject')) {
            Schema::table('activities', function (Blueprint $table) {
                $table->dropColumn('audit_subject');
            });
        }
    }
};
