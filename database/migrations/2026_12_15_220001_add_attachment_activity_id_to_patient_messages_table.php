<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The file activity that holds the attachments of a message (ticket PatientPortaal 11).
     */
    public function up(): void
    {
        Schema::table('patient_messages', function (Blueprint $table) {
            $table->unsignedInteger('attachment_activity_id')->nullable()->after('activity_id');
            $table->foreign('attachment_activity_id')->references('id')->on('activities')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('patient_messages', function (Blueprint $table) {
            $table->dropForeign(['attachment_activity_id']);
            $table->dropColumn('attachment_activity_id');
        });
    }
};
