<?php

namespace Webkul\User\Models;

use App\Enums\RoleCode;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use App\Services\Insurance\InsuranceAuditLogger;
use Illuminate\Database\Eloquent\Model;
use Webkul\User\Contracts\Role as RoleContract;

class Role extends Model implements RoleContract
{
    use HasFactory;
    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'name',
        'description',
        'permission_type',
        'permissions',
        'code',
    ];

    protected $casts = [
        'permissions' => 'array',
        'code'        => RoleCode::class,
    ];

    /** Permission to manage the health insurer list. */
    public const HEALTH_INSURERS_PERMISSION = 'settings.health_insurers';

    /**
     * Granting or revoking the right to manage health insurers is audited (level 2).
     */
    protected static function booted(): void
    {
        static::created(fn (self $role) => static::auditHealthInsurersPermission($role, false));

        static::updated(fn (self $role) => static::auditHealthInsurersPermission(
            $role,
            static::grantsHealthInsurers($role->getOriginal('permission_type'), $role->getOriginal('permissions')),
        ));
    }

    private static function auditHealthInsurersPermission(self $role, bool $before): void
    {
        $after = static::grantsHealthInsurers($role->permission_type, $role->permissions);

        if ($before === $after) {
            return;
        }

        app(InsuranceAuditLogger::class)->record(
            $after ? InsuranceAuditLogger::ACTION_ROLE_GRANTED : InsuranceAuditLogger::ACTION_ROLE_REVOKED,
            InsuranceAuditLogger::SUBJECT_ROLE,
            $role->id,
            ['permissions'],
            ['role' => $role->name, 'permission' => self::HEALTH_INSURERS_PERMISSION],
        );
    }

    private static function grantsHealthInsurers(?string $type, mixed $permissions): bool
    {
        return $type === 'all' || in_array(self::HEALTH_INSURERS_PERMISSION, (array) $permissions, true);
    }

    /**
     * Get the users.
     */
    public function users()
    {
        return $this->hasMany(UserProxy::modelClass());
    }

    /**
     * Create a new factory instance for the model.
     *
     * @return \Illuminate\Database\Eloquent\Factories\Factory
     */
    protected static function newFactory()
    {
        return \Database\Factories\RoleFactory::new();
    }
}
