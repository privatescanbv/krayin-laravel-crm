<?php

use App\Support\Insurance\HealthInsurerStarterList;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('health_insurers')) {
            Schema::create('health_insurers', function (Blueprint $table) {
                $table->id();
                $table->string('code', 60)->unique()->comment('Stable key of the starter list; immutable');
                $table->string('name', 100)->unique();
                $table->boolean('is_active')->default(true);
                $table->unsignedInteger('created_by')->nullable();
                $table->unsignedInteger('updated_by')->nullable();
                $table->timestamps();
            });
        }

        // insertOrIgnore: running again adds no duplicates and keeps renamed or deactivated insurers.
        DB::table('health_insurers')->insertOrIgnore(array_map(fn (array $entry) => $entry + [
            'is_active'  => true,
            'created_at' => now(),
            'updated_at' => now(),
        ], HealthInsurerStarterList::entries()));
    }

    public function down(): void
    {
        Schema::dropIfExists('health_insurers');
    }
};
