<?php

namespace App\Models;

use App\Models\Concerns\AppendOnlyChain;
use App\Support\Insurance\InsuranceActor;
use Illuminate\Database\Eloquent\Model;

/**
 * Audit log (level 3) of insurance data: changes, views and changes to the insurer list.
 *
 * It never holds values of patient data, only the names of changed fields. Old and new values are only in
 * the protected business history (InsuranceHistory). Rows are written through InsuranceAuditLogger only.
 *
 * @mixin IdeHelperInsuranceAuditLog
 */
final class InsuranceAuditLog extends Model
{
    use AppendOnlyChain {
        contextAttributes as protected baseContextAttributes;
    }

    public $timestamps = false;

    protected $guarded = ['*'];

    protected $hidden = ['previous_hash', 'hash'];

    protected static function hashedAttributes(): array
    {
        return ['sequence', 'occurred_at', 'actor_id', 'actor', 'channel', 'ip', 'action', 'subject_type', 'subject_id', 'fields', 'details'];
    }

    protected static function contextAttributes(): array
    {
        return [
            ...self::baseContextAttributes(),
            'ip' => in_array(InsuranceActor::current()['channel'], ['web', 'api'], true) ? request()->ip() : null,
        ];
    }

    protected static function chainAttributes(): array
    {
        return [];
    }

    /**
     * @return list<string>
     */
    public function changedFields(): array
    {
        return json_decode($this->fields ?? '[]', true) ?: [];
    }

    /**
     * @return array<string, mixed>
     */
    public function detailsArray(): array
    {
        return json_decode($this->details ?? '[]', true) ?: [];
    }
}
