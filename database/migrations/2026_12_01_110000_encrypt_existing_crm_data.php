<?php

use App\Casts\EncryptedString;
use App\Support\EncryptedColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Eenmalig `crm:encrypt-data`: leesbare waarden in versleutelde kolommen alsnog versleutelen.
 * Blijft er iets leesbaar, dan blijft de migratie openstaan. Waarden die met een andere sleutel
 * zijn versleuteld kan geen migratie herstellen: die worden gemeld en blijven staan.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Ook op een verse database (en in tests) niets te doen.
        if (! $this->hasPlaintext()) {
            return;
        }

        Artisan::call('crm:encrypt-data', ['--force' => true]);

        echo Artisan::output();

        if ($this->hasPlaintext()) {
            throw new RuntimeException('crm:encrypt-data liet leesbare waarden achter, zie de uitvoer hierboven.');
        }
    }

    public function down(): void
    {
        // Niet terugdraaien: versleutelde waarden blijven leesbaar voor de applicatie.
    }

    private function hasPlaintext(): bool
    {
        foreach (EncryptedColumns::COLUMNS as $table => $columns) {
            foreach ($columns as $column) {
                // Columns added by later migrations do not exist yet on a fresh database.
                if (! Schema::hasColumn($table, $column)) {
                    continue;
                }

                $exists = DB::table($table)
                    ->whereNotNull($column)
                    ->where($column, '!=', '')
                    ->where($column, 'not like', EncryptedString::ENCRYPTED_PREFIX.'%')
                    ->exists();

                if ($exists) {
                    return true;
                }
            }
        }

        return false;
    }
};
