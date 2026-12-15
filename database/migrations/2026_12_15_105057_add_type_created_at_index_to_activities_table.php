<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The logboek lists system activities, newest first.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasIndex('activities', 'activities_type_created_at_idx')) {
            return;
        }

        Schema::table('activities', function (Blueprint $table) {
            $table->index(['type', 'created_at'], 'activities_type_created_at_idx');
        });
    }

    public function down(): void
    {
        if (! Schema::hasIndex('activities', 'activities_type_created_at_idx')) {
            return;
        }

        Schema::table('activities', function (Blueprint $table) {
            $table->dropIndex('activities_type_created_at_idx');
        });
    }
};
