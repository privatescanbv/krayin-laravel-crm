<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Database\Eloquent\ComparesCastableAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Encrypts a string for storage and decrypts on read.
 *
 * Notes:
 * - A value that is encrypted but cannot be decrypted (wrong APP_KEY) reads as null and is never
 *   overwritten by an empty value or encrypted a second time.
 * - Legacy plaintext is returned as is; `crm:encrypt-data` encrypts it at rest.
 *
 * @implements CastsAttributes<?string, ?string>
 */
class EncryptedString implements CastsAttributes, ComparesCastableAttributes
{
    /** Every encrypted Laravel value starts with base64('{"iv":'). */
    public const ENCRYPTED_PREFIX = 'eyJpdiI6';

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (! $this->isEncrypted($value)) {
            return (string) $value;
        }

        try {
            return Crypt::decryptString($value);
        } catch (Throwable) {
            Log::warning('EncryptedString: waarde niet te ontsleutelen, controleer APP_KEY', [
                'model' => $model::class,
                'id'    => $model->getKey(),
                'field' => $key,
            ]);

            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): array
    {
        if ($value === null || $value === '') {
            $current = $attributes[$key] ?? null;

            // An unreadable value shows as an empty field; saving that form must not erase it.
            return [$key => $this->isUnreadable($current) ? $current : null];
        }

        if ($this->isEncrypted($value)) {
            return [$key => $value];
        }

        return [$key => Crypt::encryptString((string) $value)];
    }

    /**
     * Encrypting the same value twice gives different ciphertext, so compare the plaintext.
     */
    public function compare(Model $model, string $key, mixed $firstValue, mixed $secondValue): bool
    {
        return $this->plain($firstValue) === $this->plain($secondValue);
    }

    private function plain(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (! $this->isEncrypted($value)) {
            return (string) $value;
        }

        try {
            return Crypt::decryptString($value);
        } catch (Throwable) {
            return (string) $value;
        }
    }

    private function isEncrypted(mixed $value): bool
    {
        return is_string($value) && str_starts_with($value, self::ENCRYPTED_PREFIX);
    }

    private function isUnreadable(mixed $value): bool
    {
        if (! $this->isEncrypted($value)) {
            return false;
        }

        try {
            Crypt::decryptString($value);

            return false;
        } catch (Throwable) {
            return true;
        }
    }
}
