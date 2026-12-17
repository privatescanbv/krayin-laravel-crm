<?php

namespace App\Console\Commands;

use App\Casts\EncryptedString;
use App\Support\EncryptedColumns;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class EncryptCrmDataCommand extends Command
{
    use ConfirmableTrait;

    protected $signature = 'crm:encrypt-data
        {--dry-run : Alleen tellen en controleren of alles leesbaar is}
        {--reencrypt : Ook versleutelde waarden opnieuw versleutelen met de huidige APP_KEY (na rotatie)}
        {--force : Niet om bevestiging vragen in productie}';

    protected $description = 'Versleutel leesbare waarden, of zet alles om naar de huidige APP_KEY. Maak eerst een backup.';

    private Encrypter $currentKeyOnly;

    /** @var array<string, array{plain: int, encrypted: int, old_key: int, written: int, failed: int}> */
    private array $counts = [];

    public function handle(): int
    {
        if (! $this->option('dry-run') && ! $this->confirmToProceed('Versleutelde gegevens worden herschreven. Is er een backup?')) {
            return self::FAILURE;
        }

        // Zonder APP_PREVIOUS_KEYS: zo is te zien wat nog van een oude sleutel afhangt.
        $this->currentKeyOnly = new Encrypter(Crypt::getKey(), config('app.cipher'));

        if ($this->option('reencrypt') && blank(config('insurance.chain_key'))) {
            $this->warn('INSURANCE_CHAIN_KEY is leeg: zet die op de waarde van de oude APP_KEY, anders klopt de hashketen van de verzekeringshistorie niet meer (crm:verify-insurance-integrity).');
        }

        if ($this->option('reencrypt') && blank(config('anamnesis.audit_chain_key'))) {
            $this->warn('FORM_AUDIT_CHAIN_KEY is leeg: zet die op de waarde van de oude APP_KEY, anders klopt de hashketen van de formulier-auditregels niet meer (crm:verify-form-audit-integrity).');
        }

        foreach (EncryptedColumns::COLUMNS as $table => $columns) {
            foreach ($columns as $column) {
                if (! Schema::hasColumn($table, $column)) {
                    continue;
                }

                $this->convertColumn($table, $column);
            }
        }

        $this->table(
            ['Kolom', 'Was leesbaar', 'Was versleuteld', 'Alleen oude sleutel', 'Geschreven', 'Mislukt'],
            collect($this->counts)->map(fn (array $count, string $label) => [$label, ...array_values($count)])->values(),
        );

        Log::info('crm:encrypt-data uitgevoerd', [
            'actor'     => 'console:crm:encrypt-data',
            'dry_run'   => (bool) $this->option('dry-run'),
            'reencrypt' => (bool) $this->option('reencrypt'),
            'counts'    => $this->counts,
        ]);

        return array_sum(array_column($this->counts, 'failed')) === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function convertColumn(string $table, string $column): void
    {
        $label = $table.'.'.$column;
        $this->counts[$label] = ['plain' => 0, 'encrypted' => 0, 'old_key' => 0, 'written' => 0, 'failed' => 0];

        // Query builder: casts niet toepassen, geen model-events en updated_at niet wijzigen.
        DB::table($table)
            ->select(['id', $column])
            ->whereNotNull($column)
            ->where($column, '!=', '')
            ->chunkById(200, function (Collection $rows) use ($table, $column, $label) {
                foreach ($rows as $row) {
                    $this->convertValue($table, $column, $label, $row->id, (string) $row->{$column});
                }
            });
    }

    private function convertValue(string $table, string $column, string $label, int|string $id, string $stored): void
    {
        $isEncrypted = str_starts_with($stored, EncryptedString::ENCRYPTED_PREFIX);
        $plain = $stored;

        if ($isEncrypted) {
            try {
                $plain = $this->currentKeyOnly->decryptString($stored);
            } catch (DecryptException) {
                try {
                    $plain = Crypt::decryptString($stored);
                    $this->counts[$label]['old_key']++;
                } catch (DecryptException) {
                    $this->counts[$label]['failed']++;
                    $this->error("Niet te ontsleutelen: {$label} id {$id}");

                    return;
                }
            }
        }

        $this->counts[$label][$isEncrypted ? 'encrypted' : 'plain']++;

        if ($this->option('dry-run') || ($isEncrypted && ! $this->option('reencrypt'))) {
            return;
        }

        $encrypted = Crypt::encryptString($plain);

        // Voorwaarde op de oude waarde: een intussen gewijzigde waarde niet overschrijven.
        if (Crypt::decryptString($encrypted) === $plain
            && DB::table($table)->where('id', $id)->where($column, $stored)->update([$column => $encrypted]) === 1) {
            $this->counts[$label]['written']++;

            return;
        }

        $this->counts[$label]['failed']++;
        $this->error("Niet geschreven: {$label} id {$id}");
    }
}
