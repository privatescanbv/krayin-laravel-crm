<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activities', function (Blueprint $table) {
            $table->index(['is_done', 'type', 'schedule_to'], 'activities_is_done_type_schedule_to_idx');
        });

        Schema::table('emails', function (Blueprint $table) {
            $table->index(['is_read', 'folder_id'], 'emails_is_read_folder_id_idx');
        });
    }

    public function down(): void
    {
        Schema::table('activities', function (Blueprint $table) {
            $table->dropIndex('activities_is_done_type_schedule_to_idx');
        });

        Schema::table('emails', function (Blueprint $table) {
            $table->dropIndex('emails_is_read_folder_id_idx');
        });
    }
};
