<?php

namespace App\Casts;

use App\Support\Insurance\ReimbursementAmount;
use Illuminate\Database\Eloquent\Model;

/**
 * An amount in euros ("123.45", exact to the cent) stored encrypted like the BSN. NULL stays NULL (unknown) and
 * "0.00" is a real value (no reimbursement). An invalid amount is refused.
 */
class EncryptedAmount extends EncryptedString
{
    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): array
    {
        return parent::set($model, $key, ReimbursementAmount::normalize($value), $attributes);
    }
}
