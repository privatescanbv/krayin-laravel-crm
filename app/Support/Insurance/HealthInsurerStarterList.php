<?php

namespace App\Support\Insurance;

use Illuminate\Support\Str;

/**
 * Initial list of health insurers (providers of the Dutch basic health insurance).
 *
 * The list is seeded once by a migration for convenience; afterwards authorised users
 * manage the list (add, rename, deactivate) in settings. Verifying the list against
 * external sources is the responsibility of those users.
 */
final class HealthInsurerStarterList
{
    /**
     * @var array<string, string> name => insurer group (informational)
     */
    public const INSURERS = [
        'Zilveren Kruis'        => 'Achmea',
        'FBTO'                  => 'Achmea',
        'Interpolis'            => 'Achmea',
        'Avéro Achmea'          => 'Achmea',
        'De Friesland'          => 'Achmea',
        'OZF Achmea'            => 'Achmea',
        'Pro Life'              => 'Achmea',
        'CZ'                    => 'CZ groep',
        'OHRA'                  => 'CZ groep',
        'Nationale-Nederlanden' => 'CZ groep',
        'VGZ'                   => 'VGZ',
        'IZA'                   => 'VGZ',
        'IZZ'                   => 'VGZ',
        'UMC'                   => 'VGZ',
        'Univé'                 => 'VGZ',
        'Bewuzt'                => 'VGZ',
        'Menzis'                => 'Menzis',
        'Anderzorg'             => 'Menzis',
        'HEMA'                  => 'Menzis',
        'ONVZ'                  => 'ONVZ',
        'VvAA'                  => 'ONVZ',
        'PNOZ'                  => 'ONVZ',
        'DSW'                   => 'DSW',
        'Stad Holland'          => 'DSW',
        'inTwente'              => 'DSW',
        'Zorg en Zekerheid'     => 'Zorg en Zekerheid',
        'AZVZ'                  => 'Zorg en Zekerheid',
        'Eno'                   => 'Eno',
        'Salland'               => 'Eno',
    ];

    /**
     * @return list<array{code: string, name: string}>
     */
    public static function entries(): array
    {
        return collect(self::INSURERS)
            ->keys()
            ->map(fn (string $name) => ['code' => self::code($name), 'name' => $name])
            ->all();
    }

    /**
     * Stable key of a name: lowercase, without accents, letters and digits only.
     */
    public static function code(string $name): string
    {
        return Str::limit(Str::slug(Str::ascii($name), '_'), 60, '');
    }

    /**
     * Comparison key for duplicate detection: trimmed and case insensitive.
     */
    public static function normalize(string $name): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $name)));
    }
}
