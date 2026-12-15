<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patient_messages', function (Blueprint $table) {
            $table->string('category')->nullable()->after('body');
            $table->foreignId('sales_lead_id')->nullable()->after('category')->constrained('salesleads')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('patient_messages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('sales_lead_id');
            $table->dropColumn('category');
        });
    }
};
