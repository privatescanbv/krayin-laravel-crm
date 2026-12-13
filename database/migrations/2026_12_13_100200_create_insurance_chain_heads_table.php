<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('insurance_chain_heads')) {
            return;
        }

        // Last sequence and hash per hash chain, so removal of the last row of a chain is detected.
        Schema::create('insurance_chain_heads', function (Blueprint $table) {
            $table->id();
            $table->string('chain', 100)->unique();
            $table->unsignedBigInteger('last_sequence');
            $table->char('last_hash', 64);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('insurance_chain_heads');
    }
};
