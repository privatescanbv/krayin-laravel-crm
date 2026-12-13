<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Append-only records in a hash chain.
 *
 * - Rows are only created through `appendRecord()`; update and delete are refused by the model.
 * - Each row holds a sequence number (unique per chain) and the hash of the previous row, so removed,
 *   inserted, reordered or edited rows show up in `brokenRecordIds()`.
 * - The hash is a plain SHA-256 over non-sensitive fields only (never over values of patient data):
 *   it detects manipulation, it does not prevent a database administrator from recomputing the chain.
 *   The values themselves are protected by their MAC-protected encryption.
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
     * @param  array<string, mixed>  $attributes  without sequence, previous_hash and hash
     */
    public static function appendRecord(array $attributes): static
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                return DB::transaction(function () use ($attributes) {
                    $chain = static::query();
                    foreach (static::chainAttributes() as $attribute) {
                        $chain->where($attribute, $attributes[$attribute]);
                    }

                    $last = $chain->orderByDesc('sequence')->lockForUpdate()->first();

                    $attributes['sequence'] = ($last?->sequence ?? 0) + 1;
                    $attributes['previous_hash'] = $last?->hash ?? self::GENESIS_HASH;
                    $attributes['hash'] = static::computeHash($attributes);

                    $record = new static;
                    $record->timestamps = false;

                    self::$appending = true;

                    try {
                        $record->forceFill($attributes)->save();
                    } finally {
                        self::$appending = false;
                    }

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
        $parts = array_map(fn (string $attribute) => (string) ($attributes[$attribute] ?? ''), static::hashedAttributes());

        return hash('sha256', implode('|', [$attributes['previous_hash'], ...$parts]));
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
            ->groupBy(fn ($row) => implode(':', array_map(fn ($attribute) => $row->getAttribute($attribute), static::chainAttributes())));

        foreach ($chains as $rows) {
            $previous = self::GENESIS_HASH;
            $sequence = 0;

            foreach ($rows->sortBy('sequence') as $row) {
                $sequence++;

                if ((int) $row->sequence !== $sequence
                    || $row->previous_hash !== $previous
                    || $row->hash !== static::computeHash($row->getAttributes())) {
                    $broken[] = (int) $row->id;
                }

                $previous = $row->hash;
            }
        }

        return $broken;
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
