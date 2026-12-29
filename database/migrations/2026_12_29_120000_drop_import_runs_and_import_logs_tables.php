<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The Sugar import log (import_runs, import_logs) is no longer used: the models and repositories are gone.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('import_logs');
        Schema::dropIfExists('import_runs');
    }

    public function down(): void
    {
        Schema::create('import_runs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->string('status')->default('running');
            $table->string('import_type')->nullable();
            $table->integer('records_processed')->default(0);
            $table->integer('records_imported')->default(0);
            $table->integer('records_skipped')->default(0);
            $table->integer('records_errored')->default(0);
            $table->timestamps();
        });

        Schema::create('import_logs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('import_run_id');
            $table->string('level');
            $table->text('message');
            $table->json('context')->nullable();
            $table->string('record_id')->nullable();
            $table->timestamps();

            $table->foreign('import_run_id')->references('id')->on('import_runs')->onDelete('cascade');
        });
    }
};
