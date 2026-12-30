<?php

namespace App\Services\InfoCards;

use App\Models\InfoCard;

/**
 * Result of {@see InfoCardSelector}: the selected cards (each once, with where they were found) and the warnings.
 */
final class InfoCardSelection
{
    public const WARNING_NO_CARD = 'no_card';

    public const WARNING_DRAFT_ONLY = 'draft_only';

    public const WARNING_MISSING_LANGUAGE = 'missing_language';

    /** @var array<int, array{card: InfoCard, found_via: list<string>}> */
    private array $cards = [];

    /** @var array<string, array{type: string, message: string}> */
    private array $warnings = [];

    public function add(InfoCard $card, string $foundVia): void
    {
        $this->cards[$card->id] ??= ['card' => $card, 'found_via' => []];

        if (! in_array($foundVia, $this->cards[$card->id]['found_via'], true)) {
            $this->cards[$card->id]['found_via'][] = $foundVia;
        }
    }

    public function warn(string $type, string $message): void
    {
        $this->warnings[$type.':'.$message] = ['type' => $type, 'message' => $message];
    }

    /**
     * @return list<array{card: InfoCard, found_via: list<string>}>
     */
    public function cards(): array
    {
        return array_values($this->cards);
    }

    /**
     * @return list<int>
     */
    public function cardIds(): array
    {
        return array_keys($this->cards);
    }

    /**
     * @return list<array{type: string, message: string}>
     */
    public function warnings(): array
    {
        return array_values($this->warnings);
    }
}
