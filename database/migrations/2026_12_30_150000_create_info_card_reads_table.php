<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Read registrations of info cards in the patient portal (ticket #789). Append-only: one row per patient, sale,
 * published version and actor. A row points at the immutable version and the sale, never at order_info_cards, so it
 * stays when a card is unlinked from an order. No content, no card name; read_at is UTC.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('info_card_reads', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('person_id')->comment('Patiënt (dossierhouder)');
            $table->foreign('person_id')->references('id')->on('persons')->cascadeOnDelete();
            $table->foreignId('sales_lead_id')->constrained('salesleads')->cascadeOnDelete();
            $table->foreignId('info_card_version_id')->constrained('info_card_versions');
            $table->unsignedInteger('actor_person_id')->nullable()->comment('Wie registreerde: de patiënt of de gemachtigde');
            $table->foreign('actor_person_id')->references('id')->on('persons')->nullOnDelete();
            $table->string('relation', 16)->comment('self of delegate');
            $table->foreignId('patient_mandate_id')->nullable()->constrained('patient_mandates')->nullOnDelete();
            $table->dateTime('read_at');
            $table->unique(['person_id', 'sales_lead_id', 'info_card_version_id', 'actor_person_id'], 'info_card_reads_person_sale_version_actor_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('info_card_reads');
    }
};
