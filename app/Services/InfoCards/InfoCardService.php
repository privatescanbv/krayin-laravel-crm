<?php

namespace App\Services\InfoCards;

use App\Models\InfoCard;
use App\Models\InfoCardVariant;
use App\Models\InfoCardVersion;
use App\Support\SafeHtml;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Webkul\User\Models\User;

/**
 * Managing info cards (ticket #282): new or changed content is always a draft; publishing a language creates the next
 * immutable version. Every check and write happens in one transaction; a unique conflict becomes a field message.
 */
class InfoCardService
{
    public const MESSAGE_LANGUAGE_EXISTS = 'Deze infokaart heeft al een variant in deze taal.';

    public const MESSAGE_UNREADABLE = 'Inhoud niet leesbaar. Neem contact op met de beheerder.';

    public const MESSAGE_EMPTY = 'Lege inhoud kan niet worden gepubliceerd.';

    public const MESSAGE_RELEVANCE_REQUIRED = 'Geef aan of deze wijziging inhoudelijk relevant is voor de patiënt.';

    /**
     * @param  array{name: string, description?: ?string, template: string, product_ids?: list<int>, product_group_ids?: list<int>, language: string, content?: ?string}  $data
     */
    public function create(array $data, User $actor): InfoCard
    {
        return DB::transaction(function () use ($data, $actor): InfoCard {
            $card = InfoCard::create([
                'name'        => $data['name'],
                'description' => $data['description'] ?? null,
                'template'    => $data['template'],
                'created_by'  => $actor->id,
                'updated_by'  => $actor->id,
            ]);

            $this->syncLinks($card, $data);
            $this->createVariant($card, $data['language'], $data['content'] ?? null, $actor);

            return $card;
        });
    }

    /**
     * @param  array{name: string, description?: ?string, template: string, product_ids?: list<int>, product_group_ids?: list<int>}  $data
     */
    public function update(InfoCard $card, array $data, User $actor): void
    {
        DB::transaction(function () use ($card, $data, $actor): void {
            // An empty description never erases one that cannot be decrypted (EncryptedString keeps it).
            $card->fill([
                'name'        => $data['name'],
                'description' => $data['description'] ?? null,
                'template'    => $data['template'],
                'updated_by'  => $actor->id,
            ])->save();

            $this->syncLinks($card, $data);
        });
    }

    public function addVariant(InfoCard $card, string $language, ?string $content, User $actor): InfoCardVariant
    {
        return DB::transaction(fn () => $this->createVariant($card, $language, $content, $actor));
    }

    public function saveDraft(InfoCardVariant $variant, ?string $content, User $actor): void
    {
        DB::transaction(function () use ($variant, $content, $actor): void {
            $variant = InfoCardVariant::whereKey($variant->id)->lockForUpdate()->firstOrFail();
            $clean = SafeHtml::isEmpty($content) ? null : SafeHtml::clean($content);

            // Empty input on an unreadable draft keeps the stored value: nothing changed.
            if ($clean === null && $variant->draftIsUnreadable()) {
                return;
            }

            $latest = $variant->latestVersion;

            $variant->fill([
                'draft_content'     => $clean,
                'has_draft_changes' => $latest === null || $latest->contentIsUnreadable() || $latest->content !== $clean,
                'updated_by'        => $actor->id,
            ])->save();
        });
    }

    /**
     * Publishes the draft of one language as version n+1 (the first is 1). The first version is always relevant; from
     * version 2 the publisher must say whether the change matters to the patient.
     */
    public function publish(InfoCardVariant $variant, ?bool $isRelevantChange, User $actor): InfoCardVersion
    {
        try {
            return DB::transaction(function () use ($variant, $isRelevantChange, $actor): InfoCardVersion {
                $variant = InfoCardVariant::whereKey($variant->id)->lockForUpdate()->firstOrFail();

                if ($variant->draftIsUnreadable()) {
                    throw ValidationException::withMessages(['content' => self::MESSAGE_UNREADABLE]);
                }

                if (SafeHtml::isEmpty($variant->draft_content)) {
                    throw ValidationException::withMessages(['content' => self::MESSAGE_EMPTY]);
                }

                $next = (int) InfoCardVersion::query()
                    ->where('info_card_variant_id', $variant->id)
                    ->lockForUpdate()
                    ->max('version') + 1;

                if ($next > 1 && $isRelevantChange === null) {
                    throw ValidationException::withMessages(['is_relevant_change' => self::MESSAGE_RELEVANCE_REQUIRED]);
                }

                $version = InfoCardVersion::create([
                    'info_card_variant_id' => $variant->id,
                    'version'              => $next,
                    'content'              => SafeHtml::clean($variant->draft_content),
                    'is_relevant_change'   => $next === 1 ? true : $isRelevantChange,
                    'published_by'         => $actor->id,
                    'published_by_name'    => $actor->name,
                    'published_at'         => now('UTC'),
                ]);

                $variant->forceFill(['has_draft_changes' => false])->save();

                return $version;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['is_relevant_change' => 'Er is zojuist al een versie gepubliceerd. Vernieuw de pagina en probeer het opnieuw.']);
        }
    }

    private function createVariant(InfoCard $card, string $language, ?string $content, User $actor): InfoCardVariant
    {
        try {
            // A savepoint, so a unique conflict does not abort a surrounding transaction (PostgreSQL/MySQL alike).
            return DB::transaction(fn () => InfoCardVariant::create([
                'info_card_id'      => $card->id,
                'language'          => $language,
                'draft_content'     => SafeHtml::isEmpty($content) ? null : SafeHtml::clean($content),
                'has_draft_changes' => true,
                'created_by'        => $actor->id,
                'updated_by'        => $actor->id,
            ]));
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['language' => self::MESSAGE_LANGUAGE_EXISTS]);
        }
    }

    /**
     * @param  array{product_ids?: list<int>, product_group_ids?: list<int>}  $data
     */
    private function syncLinks(InfoCard $card, array $data): void
    {
        $card->products()->sync(array_values(array_unique(array_map('intval', $data['product_ids'] ?? []))));
        $card->productGroups()->sync(array_values(array_unique(array_map('intval', $data['product_group_ids'] ?? []))));
    }
}
