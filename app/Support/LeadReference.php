<?php

namespace App\Support;

use Webkul\Lead\Models\Lead;

/**
 * Labels and view URLs for leads, including soft-deleted records (no clickable link).
 */
final class LeadReference
{
    /**
     * @var array<int, Lead|null>
     */
    private static array $cache = [];

    public static function forgetCache(): void
    {
        self::$cache = [];
    }

    public static function lead(int $leadId): ?Lead
    {
        if (! array_key_exists($leadId, self::$cache)) {
            self::$cache[$leadId] = Lead::withTrashed()->find($leadId);
        }

        return self::$cache[$leadId];
    }

    /**
     * @param  list<int>  $leadIds
     */
    public static function preload(array $leadIds): void
    {
        $missing = array_values(array_diff(array_unique($leadIds), array_keys(self::$cache)));

        if ($missing === []) {
            return;
        }

        Lead::withTrashed()->whereIn('id', $missing)->get()->each(function (Lead $lead): void {
            self::$cache[$lead->id] = $lead;
        });

        foreach ($missing as $id) {
            self::$cache[$id] ??= null;
        }
    }

    public static function isViewable(int $leadId): bool
    {
        $lead = self::lead($leadId);

        return $lead !== null && ! $lead->trashed();
    }

    /**
     * @return array{id: int, name: string, url: ?string, deleted: bool}
     */
    public static function presentation(int $leadId, string $fragment = ''): array
    {
        $lead = self::lead($leadId);

        if ($lead === null) {
            return [
                'id'      => $leadId,
                'name'    => "Lead niet gevonden (#{$leadId})",
                'url'     => null,
                'deleted' => true,
            ];
        }

        if ($lead->trashed()) {
            return [
                'id'      => $leadId,
                'name'    => self::deletedLabel($leadId, $lead->name),
                'url'     => null,
                'deleted' => true,
            ];
        }

        $url = route('admin.leads.view', $leadId);

        if ($fragment !== '') {
            $url .= str_starts_with($fragment, '#') ? $fragment : '#'.$fragment;
        }

        $name = trim((string) $lead->name);

        return [
            'id'      => $leadId,
            'name'    => $name !== '' ? $name : "#{$leadId}",
            'url'     => $url,
            'deleted' => false,
        ];
    }

    public static function viewUrl(int $leadId, string $fragment = ''): ?string
    {
        return self::presentation($leadId, $fragment)['url'];
    }

    /**
     * @return array{type: string, label: string, url: ?string}
     */
    public static function activityEntitySource(int $leadId): array
    {
        $ref = self::presentation($leadId);

        return [
            'type'  => 'lead',
            'label' => $ref['deleted'] ? $ref['name'] : 'Lead: '.$ref['name'],
            'url'   => $ref['url'],
        ];
    }

    public static function deletedLabel(int $leadId, ?string $name = null): string
    {
        $name = trim((string) $name);

        if ($name !== '') {
            return "Lead verwijderd ({$name} · #{$leadId})";
        }

        return "Lead verwijderd (#{$leadId})";
    }
}
