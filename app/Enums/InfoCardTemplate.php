<?php

namespace App\Enums;

/**
 * Static layout templates for info cards (ticket #282). Staff choose one per card; the layout itself (header, footer,
 * logo, house style, contact details) is maintained centrally in the Blade view and `config('info_cards.templates')`.
 */
enum InfoCardTemplate: string
{
    case PRIVATESCAN = 'privatescan';
    case HERNIAPOLI = 'herniapoli';

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $case) => [$case->value => $case->label()])->all();
    }

    public function label(): string
    {
        return match ($this) {
            self::PRIVATESCAN => 'Privatescan',
            self::HERNIAPOLI  => 'Herniapoli',
        };
    }

    /**
     * Logo path relative to public_path(), as used by the inline-image component.
     */
    public function logoPath(): string
    {
        return match ($this) {
            self::PRIVATESCAN => 'images/logo.svg',
            self::HERNIAPOLI  => 'images/herniapoli-logo.svg',
        };
    }

    public function view(): string
    {
        return 'adminc.info_cards.templates.'.$this->value;
    }

    /**
     * Contact lines from config; empty values are left out so the line disappears.
     *
     * @return array<string, string>
     */
    public function contactDetails(): array
    {
        return array_filter(
            (array) config('info_cards.templates.'.$this->value.'.contact', []),
            fn ($value) => is_string($value) && trim($value) !== ''
        );
    }
}
