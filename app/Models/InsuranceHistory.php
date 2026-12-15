<?php

namespace App\Models;

use App\Casts\EncryptedString;
use App\Models\Concerns\AppendOnlyChain;
use Illuminate\Database\Eloquent\Model;

/**
 * Business history of the insurer and policy number of a person and the reimbursement of an order.
 *
 * Patient related: old and new value are encrypted (JSON) the same way as the BSN, and rows are never
 * changed or deleted by the application. Insurer names are stored as they were at that moment.
 *
 * @mixin IdeHelperInsuranceHistory
 */
final class InsuranceHistory extends Model
{
    use AppendOnlyChain;

    public const FIELD_INSURER = 'health_insurer';

    public const FIELD_POLICY_NUMBER = 'policy_number';

    public const FIELD_REIMBURSEMENT = 'reimbursement';

    public $timestamps = false;

    protected $guarded = ['*'];

    protected $hidden = ['old_value', 'new_value', 'previous_hash', 'hash'];

    protected $casts = [
        'old_value' => EncryptedString::class,
        'new_value' => EncryptedString::class,
    ];

    public static function encode(mixed $value): ?string
    {
        // json null would be stored as the text "null": keep a real NULL (stored as nothing) instead.
        return $value === null ? null : json_encode($value, JSON_UNESCAPED_UNICODE);
    }

    protected static function hashedAttributes(): array
    {
        return ['subject_type', 'subject_id', 'sequence', 'field', 'old_value', 'new_value', 'actor_id', 'actor', 'channel', 'occurred_at'];
    }

    protected static function attributesForHash(Model $row): array
    {
        // Through the cast: the hash covers the decrypted values, so it survives re-encryption.
        return [...$row->getAttributes(), 'old_value' => $row->old_value, 'new_value' => $row->new_value];
    }

    protected static function chainAttributes(): array
    {
        return ['subject_type', 'subject_id'];
    }

    private static function decode(?string $stored): mixed
    {
        return $stored === null ? null : json_decode($stored, true);
    }

    /**
     * Decoded old value: a string, ['id' => , 'name' => ] for the insurer, or null for empty/unknown.
     */
    public function oldValue(): mixed
    {
        return self::decode($this->old_value);
    }

    public function newValue(): mixed
    {
        return self::decode($this->new_value);
    }
}
