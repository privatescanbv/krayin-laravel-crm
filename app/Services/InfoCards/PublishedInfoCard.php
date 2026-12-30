<?php

namespace App\Services\InfoCards;

use Carbon\CarbonImmutable;

/**
 * One published version of an info card in one language, as offered by {@see InfoCardSource}. Content that cannot be
 * decrypted is reported as unreadable and never as empty.
 */
final readonly class PublishedInfoCard
{
    public function __construct(
        public int $cardId,
        public string $cardName,
        public string $template,
        public string $language,
        public int $versionId,
        public int $version,
        public CarbonImmutable $publishedAt,
        public bool $isRelevantChange,
        public ?string $content,
        public bool $contentUnreadable,
    ) {}

    /**
     * @return array{card_id: int, name: string, template: string, language: string, version_id: int, version: int, published_at: string, is_relevant_change: bool, content: ?string, content_unreadable: bool}
     */
    public function toArray(): array
    {
        return [
            'card_id'            => $this->cardId,
            'name'               => $this->cardName,
            'template'           => $this->template,
            'language'           => $this->language,
            'version_id'         => $this->versionId,
            'version'            => $this->version,
            'published_at'       => $this->publishedAt->utc()->toIso8601ZuluString(),
            'is_relevant_change' => $this->isRelevantChange,
            'content'            => $this->content,
            'content_unreadable' => $this->contentUnreadable,
        ];
    }
}
