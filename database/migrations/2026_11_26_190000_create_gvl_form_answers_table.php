<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gvl_form_answers', function (Blueprint $table) {
            $table->id();
            // Een formulier kan aan meerdere anamneses hangen, daarom per formulier en niet per koppeling.
            $table->string('gvl_form_id')->unique();
            $table->string('form_type');
            // Versleuteld: gezondheidsgegevens.
            $table->longText('answers');
            $table->timestamp('fetched_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gvl_form_answers');
    }
};
