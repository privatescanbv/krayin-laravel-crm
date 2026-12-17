<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Uiterste invuldatum van een formulier (#732), in UTC. DATETIME en geen TIMESTAMP: MySQL rekent een
 * TIMESTAMP om met de tijdzone van de sessie. Bestaande formulieren houden null (geen terugwerkende kracht).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('anamnesis_gvl_forms', function (Blueprint $table) {
            $table->dateTime('deadline_at')->nullable()->after('withdrawn_at');
        });
    }

    public function down(): void
    {
        Schema::table('anamnesis_gvl_forms', function (Blueprint $table) {
            $table->dropColumn('deadline_at');
        });
    }
};
