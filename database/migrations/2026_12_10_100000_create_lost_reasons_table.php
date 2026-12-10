<?php

use App\Enums\LostReason;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('lost_reasons')) {
            Schema::create('lost_reasons', function (Blueprint $table) {
                $table->id();
                $table->string('code', 50)->unique()->comment('Stored in lost_reason of leads, salesleads and orders; immutable');
                $table->string('label', 100)->unique();
                $table->unsignedInteger('created_by')->nullable();
                $table->unsignedInteger('updated_by')->nullable();
                $table->timestamps();
            });
        }

        // insertOrIgnore: running again adds no duplicates and keeps renamed labels.
        DB::table('lost_reasons')->insertOrIgnore(array_map(fn (LostReason $reason) => [
            'code'       => $reason->value,
            'label'      => $reason->label(),
            'created_at' => now(),
            'updated_at' => now(),
        ], LostReason::cases()));
    }

    public function down(): void
    {
        Schema::dropIfExists('lost_reasons');
    }
};
