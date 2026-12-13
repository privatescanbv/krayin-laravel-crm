<?php

namespace App\Models\Concerns;

use App\Support\Insurance\InsuranceActor;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use LogicException;
use Throwable;

/**
 * Append-only records in a hash chain.
 *
 * - Rows are only created through `appendRecord()`; update and delete are refused by the model.
 * - Each row holds a sequence number (unique per chain) and the hash of the previous row, so removed,
 *   inserted, reordered or edited rows show up in `brokenRecordIds()`.
 * - The hash is a keyed HMAC-SHA256 (config insurance.chain_key, default derived from APP_KEY) over all
 *   fields, including the (decrypted) values of patient data. Being keyed, the hash reveals nothing about
 *   those values and cannot be recomputed by someone with database access only.
 * - The last sequence and hash of each chain are kept in `insurance_chain_heads`, so removing the last row
 *   of a chain shows up in `brokenChains()`. `crm:verify-insurance-integrity` runs both checks.
 */
trait AppendOnlyChain
{
    private static bool $appending = false;

    public const GENESIS_HASH = '0000000000000000000000000000000000000000000000000000000000000000';

    public static function bootAppendOnlyChain(): void
    {
        static::creating(function () {
            if (! self::$appending) {
                throw new LogicException('Records of this kind can only be added through appendRecord().');
            }
        });

        static::updating(fn () => throw new LogicException('Records of this kind cannot be changed.'));
        static::deleting(fn () => throw new LogicException('Records of this kind cannot be deleted.'));
    }

    /**
     * Actor, channel and time are always those of the current context: whatever the caller passes for them
     * is replaced here, at the moment of writing, so no code path can write a record on behalf of another actor.
     *
     * @param  array<string, mixed>  $attributes  without sequence, previous_hash and hash
     */
    public static function appendRecord(array $attributes): static
    {
        $attributes = [...array_intersect_key($attributes, array_flip(static::hashedAttributes())), ...static::contextAttributes()];

        for ($attempt = 1; ; $attempt++) {
            try {
                return DB::transaction(function () use ($attributes) {
                    $chain = static::query();
                    foreach (static::chainAttributes() as $attribute) {
                        $chain->where($attribute, $attributes[$attribute]);
                    }

                    $last = $chain->orderByDesc('sequence')->lockForUpdate()->first();

                    // A chain whose rows were all purged continues after its recorded head.
                    $head = $last === null ? DB::table('insurance_chain_heads')->where('chain', static::chainKey($attributes))->first() : null;

                    $attributes['sequence'] = ($last?->sequence ?? $head?->last_sequence ?? 0) + 1;
                    $attributes['previous_hash'] = $last?->hash ?? $head?->last_hash ?? self::GENESIS_HASH;
                    $attributes['hash'] = static::computeHash($attributes);

                    $record = new static;
                    $record->timestamps = false;

                    self::$appending = true;

                    try {
                        $record->forceFill($attributes)->save();
                    } finally {
                        self::$appending = false;
                    }

                    DB::table('insurance_chain_heads')->updateOrInsert(
                        ['chain' => static::chainKey($attributes)],
                        ['last_sequence' => $attributes['sequence'], 'last_hash' => $attributes['hash']],
                    );

                    return $record;
                });
            } catch (UniqueConstraintViolationException $exception) {
                // A concurrent request took the same sequence number: take the next one.
                if ($attempt === 5) {
                    throw $exception;
                }
            }
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public static function computeHash(array $attributes): string
    {
        $parts = array_map(fn (string $attribute) => $attributes[$attribute] ?? null, static::hashedAttributes());

        // JSON keeps field boundaries and the difference between NULL and an empty string unambiguous.
        $payload = json_encode([$attributes['previous_hash'], ...array_map(fn ($part) => $part === null ? null : (string) $part, $parts)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return hash_hmac('sha256', $payload, static::chainKeyMaterial());
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public static function chainKey(array $attributes): string
    {
        return (new static)->getTable().':'.implode(':', array_map(fn (string $attribute) => (string) $attributes[$attribute], static::chainAttributes()));
    }

    /**
     * Ids of rows that do not fit their chain; empty when every chain is intact.
     *
     * @return list<int>
     */
    public static function brokenRecordIds(?Builder $query = null): array
    {
        $broken = [];

        $chains = ($query ?? static::query())->orderBy('id')->get()
            ->groupBy(fn ($row) => static::chainKey($row->getAttributes()));

        $bases = DB::table('insurance_chain_heads')->where('chain', 'like', (new static)->getTable().':%')->get()->keyBy('chain');

        foreach ($chains as $chainKey => $rows) {
            // After a retention purge the chain starts at its checkpoint instead of at the beginning.
            $previous = $bases->get($chainKey)?->base_hash ?? self::GENESIS_HASH;
            $sequence = (int) ($bases->get($chainKey)?->base_sequence ?? 0);

            foreach ($rows->sortBy('sequence') as $row) {
                $sequence++;

                try {
                    $valid = (int) $row->sequence === $sequence
                        && $row->previous_hash === $previous
                        && hash_equals((string) $row->hash, static::computeHash(static::attributesForHash($row)));
                } catch (Throwable) {
                    $valid = false; // a value that can no longer be decrypted
                }

                if (! $valid) {
                    $broken[] = (int) $row->id;
                }

                $previous = $row->hash;
            }
        }

        return $broken;
    }

    /**
     * Chains whose last row is missing or replaced: the recorded head (last sequence and hash) does not match
     * the actual last row, or rows exist without a recorded head.
     *
     * @return list<string> chain keys
     */
    public static function brokenChains(): array
    {
        $last = static::query()->orderBy('sequence')->get()->groupBy(fn ($row) => static::chainKey($row->getAttributes()))
            ->map(fn ($rows) => $rows->last());

        $heads = DB::table('insurance_chain_heads')->where('chain', 'like', (new static)->getTable().':%')->get()->keyBy('chain');

        $broken = [];

        foreach ($heads as $chain => $head) {
            $row = $last->get($chain);

            // A chain without rows is only fine when everything was purged by the retention job.
            if ($row === null) {
                if ((int) $head->base_sequence !== (int) $head->last_sequence || $head->base_hash !== $head->last_hash) {
                    $broken[] = $chain;
                }

                continue;
            }

            if ((int) $row->sequence !== (int) $head->last_sequence || $row->hash !== $head->last_hash) {
                $broken[] = $chain;
            }
        }

        foreach ($last->keys()->diff($heads->keys()) as $chain) {
            $broken[] = $chain;
        }

        return $broken;
    }

    /**
     * Retention: removes the rows of each chain that are older than the cutoff, always from the start of the
     * chain, and keeps the last removed row as the checkpoint of that chain. The remaining rows then still
     * verify (brokenRecordIds / brokenChains). This is the only way rows are ever removed.
     *
     * @param  callable(string, string): CarbonInterface  $cutoffFor  receives the subject type of a row
     *                                                                (history) or '' and returns the cutoff
     * @return int number of removed rows
     */
    public static function purgeExpired(callable $cutoffFor): int
    {
        return DB::transaction(function () use ($cutoffFor) {
            $removed = 0;

            $chains = static::query()->orderBy('sequence')->lockForUpdate()->get()
                ->groupBy(fn ($row) => static::chainKey($row->getAttributes()));

            foreach ($chains as $chainKey => $rows) {
                $expired = [];

                foreach ($rows as $row) {
                    $cutoff = $cutoffFor((string) ($row->subject_type ?? ''), $chainKey);

                    if ($row->occurred_at >= $cutoff->copy()->utc()->format('Y-m-d H:i:s.u')) {
                        break; // only a contiguous start of the chain can be removed
                    }

                    $expired[] = $row;
                }

                if ($expired === []) {
                    continue;
                }

                $lastExpired = end($expired);

                DB::table('insurance_chain_heads')->where('chain', $chainKey)->update([
                    'base_sequence' => $lastExpired->sequence,
                    'base_hash'     => $lastExpired->hash,
                ]);

                $removed += static::query()->toBase()->whereIn('id', array_map(fn ($row) => $row->id, $expired))->delete();
            }

            return $removed;
        });
    }

    /**
     * Attributes taken from the current context (actor, channel, time), never from the caller.
     *
     * @return array<string, mixed>
     */
    protected static function contextAttributes(): array
    {
        $actor = InsuranceActor::current();

        return [
            'occurred_at' => now('UTC')->format('Y-m-d H:i:s.u'),
            'actor_id'    => $actor['id'],
            'actor'       => $actor['label'],
            'channel'     => $actor['channel'],
        ];
    }

    protected static function chainKeyMaterial(): string
    {
        $key = config('insurance.chain_key') ?: config('app.key');

        return hash('sha256', 'insurance-chain|'.$key, true);
    }

    /**
     * Attributes of a stored row as they were hashed (encrypted values decrypted).
     *
     * @return array<string, mixed>
     */
    protected static function attributesForHash(Model $row): array
    {
        return $row->getAttributes();
    }

    /**
     * Attributes that make up the hash, in a fixed order.
     *
     * @return list<string>
     */
    abstract protected static function hashedAttributes(): array;

    /**
     * Attributes that identify the chain a row belongs to.
     *
     * @return list<string>
     */
    abstract protected static function chainAttributes(): array;
}
