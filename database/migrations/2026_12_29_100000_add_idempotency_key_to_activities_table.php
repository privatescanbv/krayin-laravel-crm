<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A task that another application may report more than once (the Forms alert, ticket PatientPortaal 14) gets a
 * key here; the unique index lets the database refuse a second task, also with requests at the same moment.
 * The key is a hash: the alert key of Forms can describe an answer and stays out of the CRM.
 * Existing activities keep null. On MySQL adding a nullable column and an index runs online.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('activities', 'idempotency_key')) {
            Schema::table('activities', function (Blueprint $table) {
                $table->char('idempotency_key', 64)->nullable();
            });
        }

        if (! Schema::hasIndex('activities', 'activities_idempotency_key_unique')) {
            Schema::table('activities', function (Blueprint $table) {
                $table->unique('idempotency_key', 'activities_idempotency_key_unique');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasIndex('activities', 'activities_idempotency_key_unique')) {
            Schema::table('activities', function (Blueprint $table) {
                $table->dropUnique('activities_idempotency_key_unique');
            });
        }

        if (Schema::hasColumn('activities', 'idempotency_key')) {
            Schema::table('activities', function (Blueprint $table) {
                $table->dropColumn('idempotency_key');
            });
        }
    }
};
