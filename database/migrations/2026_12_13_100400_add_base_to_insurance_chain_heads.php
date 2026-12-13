<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('insurance_chain_heads', 'base_sequence')) {
            return;
        }

        // After a retention purge a chain starts at its checkpoint: the last purged row (sequence and hash),
        // so the remaining rows still verify. 0 / all zeros is the start of an unpurged chain.
        Schema::table('insurance_chain_heads', function (Blueprint $table) {
            $table->unsignedBigInteger('base_sequence')->default(0);
            $table->char('base_hash', 64)->default(str_repeat('0', 64));
        });
    }

    public function down(): void
    {
        Schema::table('insurance_chain_heads', fn (Blueprint $table) => $table->dropColumn(['base_sequence', 'base_hash']));
    }
};
