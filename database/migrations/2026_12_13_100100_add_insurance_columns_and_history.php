<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('persons', function (Blueprint $table) {
            if (! Schema::hasColumn('persons', 'health_insurer_id')) {
                $table->unsignedBigInteger('health_insurer_id')->nullable()->after('national_identification_number');
                $table->foreign('health_insurer_id')->references('id')->on('health_insurers')->restrictOnDelete();
            }

            if (! Schema::hasColumn('persons', 'insurance_policy_number')) {
                // Encrypted (EncryptedString), same as the BSN.
                $table->text('insurance_policy_number')->nullable()->after('health_insurer_id');
            }
        });

        Schema::table('orders', function (Blueprint $table) {
            if (! Schema::hasColumn('orders', 'insurance_reimbursement')) {
                // NULL = unknown, 0.00 = no reimbursement.
                $table->decimal('insurance_reimbursement', 10, 2)->nullable();
            }
        });

        if (! Schema::hasTable('insurance_histories')) {
            // Patient related history. No foreign keys: the history must outlive the person or order.
            Schema::create('insurance_histories', function (Blueprint $table) {
                $table->id();
                $table->string('subject_type', 10);
                $table->unsignedBigInteger('subject_id');
                $table->unsignedInteger('sequence');
                $table->string('field', 30);
                $table->text('old_value')->nullable()->comment('Encrypted JSON');
                $table->text('new_value')->nullable()->comment('Encrypted JSON');
                $table->unsignedInteger('actor_id')->nullable();
                $table->string('actor', 100);
                $table->string('channel', 20);
                $table->dateTime('occurred_at', 6)->comment('UTC');
                $table->char('previous_hash', 64);
                $table->char('hash', 64);
                $table->unique(['subject_type', 'subject_id', 'sequence']);
            });
        }

        if (! Schema::hasTable('insurance_audit_logs')) {
            Schema::create('insurance_audit_logs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('sequence')->unique();
                $table->dateTime('occurred_at', 6)->comment('UTC');
                $table->unsignedInteger('actor_id')->nullable();
                $table->string('actor', 100);
                $table->string('channel', 20);
                $table->string('ip', 45)->nullable();
                $table->string('action', 30);
                $table->string('subject_type', 20);
                $table->unsignedBigInteger('subject_id')->nullable();
                $table->text('fields')->nullable()->comment('Names of changed fields, never values of patient data');
                $table->text('details')->nullable()->comment('Non-patient details (insurer list changes)');
                $table->char('previous_hash', 64);
                $table->char('hash', 64);
                $table->index(['subject_type', 'subject_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('insurance_audit_logs');
        Schema::dropIfExists('insurance_histories');

        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn('insurance_reimbursement'));
        Schema::table('persons', function (Blueprint $table) {
            $table->dropForeign(['health_insurer_id']);
            $table->dropColumn(['health_insurer_id', 'insurance_policy_number']);
        });
    }
};
