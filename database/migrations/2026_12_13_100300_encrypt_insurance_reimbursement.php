<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The reimbursement of an order is patient related financial data: stored encrypted (like the BSN) instead
 * of as a readable DECIMAL. NULL (unknown) and 0.00 (no reimbursement) are kept as they are.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('orders', 'insurance_reimbursement')) {
            return;
        }

        Schema::table('orders', fn (Blueprint $table) => $table->text('insurance_reimbursement')->nullable()->change());

        DB::table('orders')->whereNotNull('insurance_reimbursement')->orderBy('id')->each(function ($order) {
            $value = (string) $order->insurance_reimbursement;

            if ($value === '' || str_starts_with($value, 'eyJpdiI6')) {
                return;
            }

            DB::table('orders')->where('id', $order->id)->update([
                'insurance_reimbursement' => Crypt::encryptString(number_format((float) $value, 2, '.', '')),
            ]);
        });
    }

    public function down(): void
    {
        // Not reverted: the encrypted values stay readable for the application.
    }
};
