<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Info card content is stored encrypted, which makes it about 1.8 times as long. A text column (64 KB) cut off content
 * from about 36.000 characters without an error (MySQL runs with strict off), after which it could not be decrypted.
 * mediumText (16 MB) holds the 200.000 characters the form accepts.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('info_card_variants', function (Blueprint $table) {
            $table->mediumText('draft_content')->nullable()->comment('Versleuteld')->change();
        });

        Schema::table('info_card_versions', function (Blueprint $table) {
            $table->mediumText('content')->comment('Versleuteld')->change();
        });
    }

    public function down(): void {}
};
