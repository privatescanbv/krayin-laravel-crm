<?php

use App\Helpers\AuditTrailMigrationHelper;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patient_message_categories', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('name', 100)->unique();
            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
            AuditTrailMigrationHelper::addAuditTrailColumns($table);
        });

        $names = ['Voorbereiding', 'Afspraak', 'Financiële vraag', 'Uitslag', 'Overig'];

        DB::table('patient_message_categories')->insert(array_map(fn (string $name, int $i) => [
            'name'       => $name,
            'is_active'  => true,
            'sort_order' => $i + 1,
            'created_at' => now(),
            'updated_at' => now(),
        ], $names, array_keys($names)));

        // The chat is not used in production yet: the old config keys are dropped, not converted.
        Schema::table('patient_messages', function (Blueprint $table) {
            $table->dropColumn('category');
        });

        Schema::table('patient_messages', function (Blueprint $table) {
            $table->foreignId('patient_message_category_id')->nullable()->after('body')
                ->constrained('patient_message_categories')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('patient_messages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('patient_message_category_id');
        });

        Schema::table('patient_messages', function (Blueprint $table) {
            $table->string('category')->nullable()->after('body');
        });

        Schema::dropIfExists('patient_message_categories');
    }
};
