<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The category belongs to the conversation (the PATIENT_MESSAGE activity), not to a single message.
 * The chat is not used in production yet, so message categories are dropped, not converted.
 *
 * Also adds the missing index on person_id: conversations (and other per-person activity lists) are
 * looked up by person_id and type.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activities', function (Blueprint $table) {
            $table->foreignId('patient_message_category_id')->nullable()->after('document_type_id')
                ->constrained('patient_message_categories')->restrictOnDelete();
            $table->index(['person_id', 'type'], 'activities_person_id_type_idx');
        });

        Schema::table('patient_messages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('patient_message_category_id');
        });
    }

    public function down(): void
    {
        Schema::table('patient_messages', function (Blueprint $table) {
            $table->foreignId('patient_message_category_id')->nullable()->after('body')
                ->constrained('patient_message_categories')->restrictOnDelete();
        });

        Schema::table('activities', function (Blueprint $table) {
            $table->dropIndex('activities_person_id_type_idx');
            $table->dropConstrainedForeignId('patient_message_category_id');
        });
    }
};
