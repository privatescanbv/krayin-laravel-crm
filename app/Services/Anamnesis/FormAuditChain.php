<?php

namespace App\Services\Anamnesis;

use App\Enums\ActivityType;
use App\Models\Concerns\AppendOnlyChain;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use LogicException;
use Webkul\Activity\Models\Activity;

/**
 * Integriteitsbescherming van de afgeschermde formulier-auditregels (#732): een hashketen binnen de bestaande
 * system activities, volgens het patroon van {@see AppendOnlyChain}, met eigen sleutel en eigen
 * keteneindpunt (niet die van de verzekeringshistorie).
 *
 * - Eén keten per bewaarcategorie ({@see CHAINS}, gelijk aan `additional.audit`): deadline per formulier,
 *   instelling, inzage. Elke regel krijgt in `additional.chain` een volgnummer, de hash van de vorige regel en zijn
 *   eigen hash: HMAC-SHA256 (sleutel `anamnesis.audit_chain_key`, standaard afgeleid van APP_KEY) over alle
 *   vastgelegde gegevens (type, titel, toelichting, actor, entity-FK's, tijdstip en de volledige `additional`,
 *   canoniek geordend).
 * - Het keteneindpunt (laatste volgnummer en hash, plus het checkpoint na opschonen) staat per keten in een eigen
 *   regel in `core_config` (`audit_chain.<keten>`), zelf ook met een HMAC: een verwijderde laatste regel of een
 *   teruggezet eindpunt valt op. Die regels bestaan vanaf de migratie, zodat ook de eerste invoer via dezelfde
 *   rijvergrendeling geserialiseerd wordt.
 * - Schrijven gebeurt alleen in de transactie van {@see Activity::recordAudit()}; een rollback neemt regel en
 *   eindpunt samen terug. `crm:verify-form-audit-integrity` controleert dagelijks, `crm:purge-form-audit` schoont
 *   alleen op als de keten klopt en houdt een checkpoint bij.
 */
class FormAuditChain
{
    public const CHAINS = [Activity::AUDIT_FORM_DEADLINE, Activity::AUDIT_FORM_DEADLINE_SETTING, Activity::AUDIT_FORMS];

    public const GENESIS_HASH = '0000000000000000000000000000000000000000000000000000000000000000';

    public const HEAD_PREFIX = 'audit_chain.';

    /**
     * Keten van een auditregel, of null als de regel niet in een keten hoort.
     *
     * @param  array<string, mixed>|null  $additional
     */
    public static function chainOf(?array $additional): ?string
    {
        $audit = $additional['audit'] ?? null;

        return in_array($audit, self::CHAINS, true) ? $audit : null;
    }

    /**
     * Startpunt van een keten zoals de migratie het aanlegt.
     *
     * @return array{code: string, value: string}
     */
    public static function genesisHead(string $chain): array
    {
        return ['code' => self::HEAD_PREFIX.$chain, 'value' => self::encodeHead($chain, [
            'last_sequence' => 0, 'last_hash' => self::GENESIS_HASH, 'base_sequence' => 0, 'base_hash' => self::GENESIS_HASH,
        ])];
    }

    /**
     * @param  array{last_sequence: int, last_hash: string, base_sequence: int, base_hash: string}  $head
     */
    private static function encodeHead(string $chain, array $head): string
    {
        $head = [
            'last_sequence' => (int) $head['last_sequence'],
            'last_hash'     => (string) $head['last_hash'],
            'base_sequence' => (int) $head['base_sequence'],
            'base_hash'     => (string) $head['base_hash'],
        ];

        return json_encode(['head' => $head, 'mac' => self::headMac($chain, $head)]);
    }

    /**
     * @return array{last_sequence: int, last_hash: string, base_sequence: int, base_hash: string}|null
     */
    private static function decodeHead(string $chain, string $value): ?array
    {
        $decoded = json_decode($value, true);
        $head = $decoded['head'] ?? null;

        if (! is_array($head) || ! is_string($decoded['mac'] ?? null)
            || ! is_int($head['last_sequence'] ?? null) || ! is_int($head['base_sequence'] ?? null)
            || ! is_string($head['last_hash'] ?? null) || ! is_string($head['base_hash'] ?? null)) {
            return null;
        }

        return hash_equals(self::headMac($chain, $head), $decoded['mac']) ? $head : null;
    }

    /**
     * @param  array<string, mixed>  $head
     */
    private static function headMac(string $chain, array $head): string
    {
        return hash_hmac('sha256', json_encode(['head', $chain, $head['last_sequence'], $head['last_hash'], $head['base_sequence'], $head['base_hash']]), self::key());
    }

    /**
     * @param  list<mixed>  $fields
     */
    private static function hash(string $chain, int $sequence, string $previous, array $fields): string
    {
        // JSON houdt veldgrenzen en het verschil tussen NULL en een lege tekst eenduidig.
        return hash_hmac('sha256', json_encode([$chain, $sequence, $previous, ...$fields], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), self::key());
    }

    /**
     * Alle vastgelegde gegevens van een regel, in vaste volgorde; `additional` canoniek (de database mag de sleutels
     * van een JSON-kolom herordenen).
     *
     * @param  array<string, mixed>  $attributes  ruwe kolomwaarden
     * @param  array<string, mixed>  $additional  zonder `chain`
     * @return list<mixed>
     */
    private static function hashedFields(array $attributes, array $additional): array
    {
        // Toewijzing aan een groep (group_id) is werkverdeling, geen auditgegeven; die vult de observer pas later.
        $columns = ['type', 'title', 'comment', 'user_id', ...Activity::entityForeignKeys(), 'created_at'];

        $values = array_map(function (string $column) use ($attributes) {
            $value = $attributes[$column] ?? null;

            return $value === null ? null : (string) ($value instanceof \BackedEnum ? $value->value : $value);
        }, $columns);

        return [...$values, self::canonical($additional)];
    }

    private static function canonical(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (! array_is_list($value)) {
            ksort($value, SORT_STRING);
        }

        return array_map(self::canonical(...), $value);
    }

    private static function key(): string
    {
        $key = config('anamnesis.audit_chain_key') ?: config('app.key');

        return hash('sha256', 'form-audit-chain|'.$key, true);
    }

    /**
     * Voegt de ketengegevens toe aan een nieuwe auditregel en schuift het keteneindpunt op. Wordt vanuit het
     * `creating`-event van Activity aangeroepen, binnen de transactie van recordAudit().
     */
    public function seal(Activity $activity): void
    {
        $chain = self::chainOf($activity->additional);

        if ($chain === null) {
            return;
        }

        if (DB::transactionLevel() === 0) {
            throw new LogicException('Formulier-auditregels worden alleen binnen een transactie vastgelegd.');
        }

        [$headId, $head] = $this->lockedHead($chain);

        // Het tijdstip ligt vast vóór de hash: Eloquent overschrijft een gezet created_at niet.
        $timestamp = $activity->freshTimestamp();
        $activity->setCreatedAt($timestamp)->setUpdatedAt($timestamp);

        $additional = $activity->additional;
        unset($additional['chain']);

        $sequence = $head['last_sequence'] + 1;
        $previous = $head['last_hash'];
        $hash = self::hash($chain, $sequence, $previous, self::hashedFields($activity->getAttributes(), $additional));

        $activity->additional = [...$additional, 'chain' => ['sequence' => $sequence, 'previous_hash' => $previous, 'hash' => $hash]];

        $this->writeHead($headId, $chain, [...$head, 'last_sequence' => $sequence, 'last_hash' => $hash]);
    }

    /**
     * Controle van alle ketens: regels die niet in hun keten passen (gewijzigd, ingevoegd, verwijderd ervoor,
     * zonder ketengegevens) en ketens waarvan het eindpunt ontbreekt, niet klopt of niet bij de laatste regel past.
     *
     * @return array{records: list<int>, chains: list<string>}
     */
    public function verify(?string $only = null): array
    {
        $result = ['records' => [], 'chains' => []];

        foreach ($only === null ? self::CHAINS : [$only] as $chain) {
            $head = $this->readHead($chain);
            $sequence = $head['base_sequence'] ?? 0;
            $previous = $head['base_hash'] ?? self::GENESIS_HASH;
            $last = null;

            foreach ($this->rows($chain)->lazyById(500) as $row) {
                $additional = json_decode((string) $row->additional, true) ?: [];
                $meta = $additional['chain'] ?? null;
                unset($additional['chain']);

                $valid = is_array($meta)
                    && ($meta['sequence'] ?? null) === $sequence + 1
                    && ($meta['previous_hash'] ?? null) === $previous
                    && is_string($meta['hash'] ?? null)
                    && hash_equals($meta['hash'], self::hash($chain, $meta['sequence'], $previous, self::hashedFields((array) $row, $additional)));

                if (! $valid) {
                    $result['records'][] = (int) $row->id;
                }

                // Na een afwijking verder vanaf deze regel: alleen de regel bij de afwijking wordt gemeld.
                $sequence = is_int($meta['sequence'] ?? null) ? $meta['sequence'] : $sequence + 1;
                $previous = is_string($meta['hash'] ?? null) ? $meta['hash'] : '';
                $last = $meta;
            }

            $headMatches = $head !== null && ($last === null
                ? $head['last_sequence'] === $head['base_sequence'] && $head['last_hash'] === $head['base_hash']
                : $head['last_sequence'] === ($last['sequence'] ?? null) && $head['last_hash'] === ($last['hash'] ?? null));

            if (! $headMatches) {
                $result['chains'][] = $chain;
            }
        }

        return $result;
    }

    /**
     * Bewaartermijn: verwijdert per keten de regels vanaf het begin die ouder zijn dan de grens, en legt de laatste
     * verwijderde regel vast als checkpoint, zodat de rest van de keten blijft kloppen. Weigert als de keten niet
     * klopt (dat zou het bewijs wissen). Het enige pad dat deze regels verwijdert.
     *
     * @return int aantal verwijderde regels
     *
     * @throws LogicException als de keten niet klopt
     */
    public function purgeExpired(string $chain, CarbonInterface $cutoff): int
    {
        return DB::transaction(function () use ($chain, $cutoff) {
            [$headId, $head] = $this->lockedHead($chain);

            $check = $this->verify($chain);

            if ($check['records'] !== [] || $check['chains'] !== []) {
                throw new LogicException("De keten {$chain} klopt niet: niets verwijderd.");
            }

            $limit = $cutoff->copy()->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s');
            $expired = [];
            $checkpoint = null;

            foreach ($this->rows($chain)->lazyById(500) as $row) {
                if ((string) $row->created_at >= $limit) {
                    break; // alleen een aaneengesloten begin van de keten
                }

                $expired[] = (int) $row->id;
                $checkpoint = json_decode((string) $row->additional, true)['chain'];
            }

            if ($expired === []) {
                return 0;
            }

            $this->writeHead($headId, $chain, [...$head, 'base_sequence' => $checkpoint['sequence'], 'base_hash' => $checkpoint['hash']]);

            $removed = 0;

            foreach (array_chunk($expired, 500) as $ids) {
                // Query builder: het Activity-model weigert systeemregels te verwijderen.
                $removed += DB::table('activities')->whereIn('id', $ids)->delete();
            }

            return $removed;
        });
    }

    /**
     * Huidig eindpunt per keten (alleen volgnummers en hashes, geen inhoud): gaat dagelijks naar de applicatielog,
     * buiten de database, zodat ook een teruggezet eindpunt achteraf aantoonbaar is.
     *
     * @return array<string, array{last_sequence: int, last_hash: string}|null>
     */
    public function heads(): array
    {
        $heads = [];

        foreach (self::CHAINS as $chain) {
            $head = $this->readHead($chain);
            $heads[$chain] = $head === null ? null : ['last_sequence' => $head['last_sequence'], 'last_hash' => $head['last_hash']];
        }

        return $heads;
    }

    private function rows(string $chain): Builder
    {
        return DB::table('activities')
            ->where('type', ActivityType::SYSTEM->value)
            ->where('additional->audit', $chain);
    }

    /**
     * Vergrendelt het keteneindpunt (op primaire sleutel: `core_config.code` heeft geen index).
     *
     * @return array{0: int, 1: array{last_sequence: int, last_hash: string, base_sequence: int, base_hash: string}}
     */
    private function lockedHead(string $chain): array
    {
        $id = DB::table('core_config')->where('code', self::HEAD_PREFIX.$chain)->orderBy('id')->value('id')
            ?? throw new LogicException("Het keteneindpunt van {$chain} ontbreekt.");

        $row = DB::table('core_config')->where('id', $id)->lockForUpdate()->first();
        $head = self::decodeHead($chain, (string) $row->value);

        if ($head === null) {
            // Niet stil verder op een gemanipuleerd eindpunt: de regel wordt wel vastgelegd, de controle meldt de keten.
            Log::critical('FormAuditChain: keteneindpunt ongeldig', ['chain' => $chain]);

            $head = json_decode((string) $row->value, true)['head'] ?? null;
            $head = is_array($head) ? $head : ['last_sequence' => 0, 'last_hash' => self::GENESIS_HASH, 'base_sequence' => 0, 'base_hash' => self::GENESIS_HASH];
        }

        return [(int) $id, $head];
    }

    /**
     * @return array{last_sequence: int, last_hash: string, base_sequence: int, base_hash: string}|null null als het
     *                                                                                                  eindpunt ontbreekt of niet klopt
     */
    private function readHead(string $chain): ?array
    {
        $rows = DB::table('core_config')->where('code', self::HEAD_PREFIX.$chain)->pluck('value');

        return $rows->count() === 1 ? self::decodeHead($chain, (string) $rows->first()) : null;
    }

    /**
     * @param  array{last_sequence: int, last_hash: string, base_sequence: int, base_hash: string}  $head
     */
    private function writeHead(int $id, string $chain, array $head): void
    {
        DB::table('core_config')->where('id', $id)->update(['value' => self::encodeHead($chain, $head), 'updated_at' => now()]);
    }
}
