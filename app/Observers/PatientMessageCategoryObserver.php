<?php

namespace App\Observers;

use App\Models\PatientMessageCategory;
use Webkul\Activity\Repositories\ActivityRepository;

/**
 * Writes every change of a chat category to the logboek (system activities), one record per changed field.
 */
class PatientMessageCategoryObserver
{
    /** column => label */
    private const FIELDS = [
        'name'       => 'Naam',
        'is_active'  => 'Actief',
        'sort_order' => 'Volgorde',
    ];

    public function __construct(protected ActivityRepository $activityRepository) {}

    public function created(PatientMessageCategory $category): void
    {
        $this->log($category, 'Chatcategorie toegevoegd', 'created', 'Naam', null, $category->name);
    }

    public function updated(PatientMessageCategory $category): void
    {
        foreach (array_intersect_key($category->getChanges(), self::FIELDS) as $column => $new) {
            $old = $category->getRawOriginal($column);

            $this->log(
                $category,
                'Chatcategorie gewijzigd',
                'updated',
                self::FIELDS[$column],
                $this->label($column, $old),
                $this->label($column, $new),
            );
        }
    }

    private function label(string $column, mixed $value): ?string
    {
        return match (true) {
            $value === null         => null,
            $column === 'is_active' => $value ? 'Ja' : 'Nee',
            default                 => (string) $value,
        };
    }

    private function log(PatientMessageCategory $category, string $title, string $action, string $attribute, ?string $old, ?string $new): void
    {
        $userId = auth()->guard('user')->id();

        $this->activityRepository->createSystem([
            'title'      => $title.': '.$category->name,
            'user_id'    => $userId,
            'additional' => [
                'subject_type' => PatientMessageCategory::AUDIT_SUBJECT,
                'subject_id'   => $category->id,
                'action'       => $action,
                'channel'      => app()->runningInConsole() ? 'console' : 'web',
                'actor'        => $userId ? ['type' => 'user', 'id' => $userId] : ['type' => 'system'],
                'attribute'    => $attribute,
                'old'          => ['value' => $old, 'label' => $old ?? 'Leeg'],
                'new'          => ['value' => $new, 'label' => $new ?? 'Leeg'],
            ],
        ]);
    }
}
