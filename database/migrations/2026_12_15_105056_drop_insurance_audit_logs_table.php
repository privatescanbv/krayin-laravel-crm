<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The insurance audit log is now kept as restricted system activities (`additional.audit = insurance`).
 * Not rolled out yet, so the rows of the separate table are not carried over.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('insurance_audit_logs');

        if (Schema::hasTable('insurance_chain_heads')) {
            DB::table('insurance_chain_heads')->where('chain', 'like', 'insurance_audit_logs:%')->delete();
        }
    }

    public function down(): void
    {
        // Not restored: the audit log lives in activities.
    }
};
