<?php

namespace App\Support\Insurance;

use Illuminate\Support\Str;

/**
 * Initial list of health insurers (providers of the Dutch basic health insurance).
 *
 * The list is seeded once by a migration; afterwards the list is managed in settings.
 * `database/data/health-insurers-source.json` holds the source snapshot that
 * `crm:compare-health-insurers` compares this list with.
 */
final class HealthInsurerStarterList
{
    /** Date the list was compiled. The date of the public source is unknown until the list is verified (see the source snapshot). */
    public const COMPILED_ON = '2026-12-13';

    /** Public sources the list has to be verified against (see the source snapshot for the status of that check). */
    public const SOURCES = [
        'Zorginstituut Nederland: overzicht zorgverzekeraars en labels',
        'Vektis: zorgverzekeraars en zorgverzekeringsgroepen',
    ];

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
