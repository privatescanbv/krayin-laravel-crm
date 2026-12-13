<?php

namespace App\Support\Insurance;

use InvalidArgumentException;

/**
 * The reimbursement of an order in euros: NULL means unknown, 0.00 means no reimbursement.
 * Works on strings only, so amounts stay exact to the cent.
 */
final class ReimbursementAmount
{
    /** Digits, optionally with a comma or dot and one or two decimals; no sign, no thousands separator. */
    public const PATTERN = '/^\d{1,8}(?:[.,]\d{1,2})?$/';

    public static function isValid(mixed $value): bool
    {
        return $value === null || (is_scalar($value) && ($value === '' || preg_match(self::PATTERN, trim((string) $value)) === 1));
    }

    /**
     * Empty becomes NULL (unknown), a valid amount becomes "123.45".
     *
     * @throws InvalidArgumentException when the value is not a valid amount
     */
    public static function normalize(mixed $value): ?string
    {
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return null;
        }

        if (! self::isValid($value)) {
            throw new InvalidArgumentException('Invalid reimbursement amount.');
        }

        [$euros, $cents] = array_pad(explode('.', str_replace(',', '.', trim((string) $value))), 2, '');

        return ltrim($euros, '0') === '' ? '0.'.str_pad($cents, 2, '0') : ltrim($euros, '0').'.'.str_pad($cents, 2, '0');
    }

    public static function format(?string $amount): string
    {
        return $amount === null ? 'Onbekend' : '€ '.number_format((float) $amount, 2, ',', '.');
    }

    /**
     * Value for a form field: "123,45" or an empty string.
     */
    public static function forInput(?string $amount): string
    {
        return $amount === null ? '' : str_replace('.', ',', $amount);
    }
}
