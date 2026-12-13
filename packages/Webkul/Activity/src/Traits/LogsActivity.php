<?php

namespace Webkul\Activity\Traits;

use App\Enums\ActivityType;
use App\Models\Department;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Webkul\Activity\Repositories\ActivityRepository;
use Webkul\Attribute\Contracts\AttributeValue;
use Webkul\Attribute\Repositories\AttributeRepository;
use Webkul\Attribute\Repositories\AttributeValueRepository;

trait LogsActivity
{
    /**
     * The "booted" method of the model.
     */
    protected static function booted(): void
    {
        static::created(function ($model) {
            $entity = $model->entity ?? $model;
            $isPerson = method_exists($entity, 'getTable') && $entity->getTable() === 'persons';
            if (! $isPerson && ! method_exists($entity, 'activities')) {
                return;
            }

            if (! $model instanceof AttributeValue) {
                $activityData = [
                    'title'   => trans('admin::app.activities.created'),
                    'user_id' => auth()->check() ? auth()->id() : null,
                ];

                // Add lead_id and optionally set group_id if this is a Lead model
                if (method_exists($model, 'getTable') && $model->getTable() === 'leads') {
                    $activityData['lead_id'] = $model->id;

                    // Try to get group_id from lead's department (optional for system activities)
                    try {
                        $activityData['group_id'] = Department::getGroupIdForLead($model);
                    } catch (Exception $e) {
                        // System activities don't require group_id, so ignore error
                    }
                }

                $activity = app(ActivityRepository::class)->createSystem($activityData);

                static::linkActivityToEntity($activity, $model);

                return;
            }

            static::logActivity($model);
        });

        static::updated(function ($model) {
            $entity = $model->entity ?? $model;
            $isPerson = method_exists($entity, 'getTable') && $entity->getTable() === 'persons';
            if (! $isPerson && ! method_exists($entity, 'activities')) {
                return;
            }

            static::logActivity($model);
        });

        static::deleting(function ($model) {
            $entity = $model->entity ?? $model;

            // Persons link activities via person_id FK (not a pivot). Soft delete must keep them
            // (merge transfers them; restore should still see the trail). Only hard delete wipes them.
            if (method_exists($entity, 'getTable') && $entity->getTable() === 'persons') {
                if (method_exists($model, 'isForceDeleting') && $model->isForceDeleting()) {
                    static::deleteActivities($model);
                }

                return;
            }

            if (! method_exists($entity, 'activities')) {
                return;
            }

            static::deleteActivities($model);
        });
    }

    /**
     * Verwijdert activiteiten van het record; systeemlogregels blijven altijd bestaan.
     */
    protected static function deleteActivities($model): void
    {
        $model->activities()->where('activities.type', '!=', ActivityType::SYSTEM->value)->delete();
    }

    /**
     * Create activity.
     */
    protected static function logActivity($model)
    {
        $customAttributes = [];

        if (method_exists($model, 'getCustomAttributes')) {
            $customAttributes = $model->getCustomAttributes()->pluck('code')->toArray();
        }

        $updatedAttributes = static::getUpdatedAttributes($model);

        foreach ($updatedAttributes as $attributeCode => $attributeData) {
            if (in_array($attributeCode, $customAttributes)) {
                continue;
            }

            $rawAttributeCode = $attributeCode;

            // Secrets: the log never holds their values, at most the last few characters.
            $visibleCharacters = property_exists(static::class, 'activityMaskedColumns')
                ? (static::$activityMaskedColumns[$rawAttributeCode] ?? null)
                : null;
            $isMasked = $visibleCharacters !== null;
            $isFieldOnly = in_array($rawAttributeCode, property_exists(static::class, 'activityFieldOnlyColumns') ? static::$activityFieldOnlyColumns : [], true);

            $attributeCode = $model->attribute?->name ?: static::resolveColumnLabel($attributeCode);

            // Check if this is a Lead model and use the new direct relationship
            $activityData = [
                'title'      => trans('admin::app.activities.updated', ['attribute' => $attributeCode]),
                'additional' => [
                    'attribute' => $attributeCode,
                    'new'       => $isFieldOnly ? ['value' => null, 'label' => 'verborgen'] : ($isMasked ? static::maskedLogValue($model->getAttribute($rawAttributeCode), $attributeData['new'], $visibleCharacters) : [
                        'value' => $attributeData['new'],
                        'label' => static::getColumnValueLabel($rawAttributeCode, $attributeData['new'], $model->attribute),
                    ]),
                    'old'       => $isFieldOnly ? ['value' => null, 'label' => 'verborgen'] : ($isMasked ? static::maskedLogValue($model->getOriginal($rawAttributeCode), $model->getRawOriginal($rawAttributeCode), $visibleCharacters) : [
                        'value' => $attributeData['old'],
                        'label' => static::getColumnValueLabel($rawAttributeCode, $attributeData['old'], $model->attribute),
                    ]),
                ],
                'user_id'    => auth()->id(),
            ];

            // Add lead_id and optionally set group_id if this is a Lead model
            if (method_exists($model, 'getTable') && $model->getTable() === 'leads') {
                $activityData['lead_id'] = $model->id;

                // Try to get group_id from lead's department (optional for system activities)
                try {
                    $activityData['group_id'] = Department::getGroupIdForLead($model);
                } catch (\Exception $e) {
                    // System activities don't require group_id, so ignore error
                }
            } elseif ($model instanceof AttributeValue && method_exists($model->entity, 'getTable') && $model->entity->getTable() === 'leads') {
                $activityData['lead_id'] = $model->entity->id;

                // Try to get group_id from lead's department (optional for system activities)
                try {
                    $activityData['group_id'] = Department::getGroupIdForLead($model->entity);
                } catch (\Exception $e) {
                    // System activities don't require group_id, so ignore error
                }
            }

            // Write after the surrounding transaction commits: the INSERT (with FK shared locks on
            // leads/groups/users) otherwise extends the lead-update lock window and deadlocks (MySQL 1213).
            // Runs immediately without an open transaction; dropped on rollback.
            DB::afterCommit(function () use ($activityData, $model) {
                $activity = app(ActivityRepository::class)->createSystem($activityData);

                static::linkActivityToEntity($activity, $model instanceof AttributeValue ? $model->entity : $model);
            });
        }
    }

    /**
     * Log entry for a secret column: no value, and a label showing only the last characters (e.g. ******345).
     *
     * @return array{value: null, label: string}
     */
    protected static function maskedLogValue(mixed $plain, mixed $stored, int $visibleCharacters): array
    {
        $length = mb_strlen((string) $plain);
        // A value too short to show a part of is masked completely.
        $hidden = $length > $visibleCharacters ? $length - $visibleCharacters : $length;

        return ['value' => null, 'label' => match (true) {
            blank($stored)                            => 'leeg',
            $visibleCharacters === 0 || blank($plain) => 'verborgen', // hidden entirely, or unreadable
            default                                   => Str::mask((string) $plain, '*', 0, $hidden),
        }];
    }

    /**
     * Link an activity to an entity using the correct path:
     * - Person entities: update person_id FK directly
     * - Lead entities: already handled via lead_id in activityData, skip attach
     * - All others with activities(): attach via pivot
     */
    private static function linkActivityToEntity(\Webkul\Activity\Models\Activity $activity, $entity): void
    {
        if (method_exists($entity, 'getTable') && $entity->getTable() === 'persons') {
            $activity->update(['person_id' => $entity->id]);
        } elseif (method_exists($entity, 'getTable') && $entity->getTable() === 'leads') {
            // lead_id already set in activityData, nothing to attach
        } elseif (method_exists($entity, 'activities')) {
            $entity->activities()->attach($activity->id);
        }
    }

    /**
     * Map known database column names to human-readable Dutch labels for system activity titles.
     * Models may define a static $activityColumnLabels array to provide additional mappings.
     */
    protected static function resolveColumnLabel(string $code): string
    {
        $defaults = [
            'group_id'               => 'Gebruikersgroep',
            'user_id'                => 'Toegewezen aan',
            'department_id'          => 'Afdeling',
            'lead_pipeline_stage_id' => 'Pipeline fase',
            'lead_pipeline_id'       => 'Pipeline',
            'lead_source_id'         => 'Bron',
            'lead_type_id'           => 'Type',
            'lead_channel_id'        => 'Kanaal',
            'organization_id'        => 'Organisatie',
        ];

        $extra = property_exists(static::class, 'activityColumnLabels') ? (static::$activityColumnLabels ?? []) : [];
        $map   = array_merge($defaults, $extra);

        return $map[$code] ?? $code;
    }

    /**
     * Map known foreign key columns to their attribute_lookups.php key, so
     * plain Eloquent column changes (no custom Attribute model involved)
     * can still resolve the id to a name instead of showing the raw id.
     * Models may define a static $activityColumnLookups array to provide additional mappings.
     */
    protected static function resolveColumnLookupType(string $code): ?string
    {
        $defaults = [
            'user_id'                => 'users',
            'organization_id'        => 'organizations',
            'lead_pipeline_stage_id' => 'lead_pipeline_stages',
            'lead_pipeline_id'       => 'lead_pipelines',
            'lead_source_id'         => 'lead_sources',
            'lead_type_id'           => 'lead_types',
        ];

        $extra = property_exists(static::class, 'activityColumnLookups') ? (static::$activityColumnLookups ?? []) : [];
        $map   = array_merge($defaults, $extra);

        return $map[$code] ?? null;
    }

    /**
     * Get the label for a changed value. Resolves foreign key ids to their
     * name via attribute_lookups.php when there is no custom Attribute
     * model to fall back on.
     */
    protected static function getColumnValueLabel(string $rawColumnCode, $value, $attribute)
    {
        if (
            ! $attribute
            && $value
            && ($lookupKey = static::resolveColumnLookupType($rawColumnCode))
        ) {
            $entity = app(AttributeRepository::class)->getLookUpEntity($lookupKey, $value);

            if ($entity?->name) {
                return $entity->name;
            }
        }

        return static::getAttributeLabel($value, $attribute);
    }

    /**
     * Get attribute label.
     */
    protected static function getAttributeLabel($value, $attribute)
    {
        return app(AttributeValueRepository::class)->getAttributeLabel($value, $attribute);
    }

    /**
     * Create activity.
     */
    protected static function getUpdatedAttributes($model)
    {
        $updatedAttributes = [];

        foreach ($model->getDirty() as $key => $value) {
            if (in_array($key, [
                'id',
                'attribute_id',
                'entity_id',
                'entity_type',
                'updated_at',
            ])) {
                continue;
            }

            $newValue = static::decodeValueIfJson($value);

            $oldValue = static::decodeValueIfJson($model->getOriginal($key));

            if ($newValue != $oldValue) {
                $updatedAttributes[$key] = [
                    'new' => $newValue,
                    'old' => $oldValue,
                ];
            }
        }

        return $updatedAttributes;
    }

    /**
     * Convert value if json.
     */
    protected static function decodeValueIfJson($value)
    {
        // Only attempt json_decode on strings
        if (is_string($value)) {
            $decoded = json_decode($value, true);

            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                $value = $decoded;
            }
        }

        if (! is_array($value)) {
            return $value;
        }

        static::ksortRecursive($value);

        return $value;
    }

    /**
     * Sort array recursively.
     */
    protected static function ksortRecursive(&$array)
    {
        if (! is_array($array)) {
            return;
        }

        ksort($array);

        foreach ($array as &$value) {
            if (! is_array($value)) {
                continue;
            }

            static::ksortRecursive($value);
        }
    }
}
