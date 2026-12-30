<?php

namespace App\Services\InfoCards;

use App\Models\InfoCardVariant;
use App\Models\InfoCardVersion;
use App\Models\Order;
use App\Support\GeneralTermsLink;
use App\Support\SafeHtml;
use Illuminate\Support\Facades\DB;

/**
 * The CRM source of info cards for the patient portal (ticket #282; the patient API, read registration and change
 * indication of #789 use only this). Always the latest publication in the requested language: a later publication also
 * counts for orders that were linked earlier, drafts never. {@see self::latestPublication()} gives no variant for a
 * language without publication; {@see self::latestPublicationOrFallback()} then takes the first published language in
 * {@see self::FALLBACK_LANGUAGES}. Nothing is cached: every call reads the current links and publications.
 */
class InfoCardSource
{
    /** Order of languages when the requested language has no publication (ticket #789). */
    public const FALLBACK_LANGUAGES = ['nl', 'en', 'de'];

    public function __construct(private readonly InfoCardRenderer $renderer) {}

    /**
     * @return list<int>
     */
    public function cardIdsForOrder(Order|int $order): array
    {
        return DB::table('order_info_cards')
            ->where('order_id', $order instanceof Order ? $order->id : $order)
            ->orderBy('info_card_id')
            ->pluck('info_card_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * Cards linked to any order of the sale (orders.sales_lead_id, every order status), with the ids of those orders.
     *
     * @return array<int, list<int>> card id => order ids, both ascending
     */
    public function cardIdsForSale(int $saleId): array
    {
        return DB::table('order_info_cards')
            ->join('orders', 'orders.id', '=', 'order_info_cards.order_id')
            ->where('orders.sales_lead_id', $saleId)
            ->orderBy('order_info_cards.info_card_id')
            ->orderBy('order_info_cards.order_id')
            ->get(['order_info_cards.info_card_id', 'order_info_cards.order_id'])
            ->groupBy('info_card_id')
            ->mapWithKeys(fn ($rows, $cardId) => [(int) $cardId => $rows->pluck('order_id')->map(fn ($id) => (int) $id)->all()])
            ->all();
    }

    /**
     * The latest publication in $language, or else in the first published language of {@see self::FALLBACK_LANGUAGES};
     * null when no language is published. Compare {@see PublishedInfoCard::$language} with $language to see a fallback.
     */
    public function latestPublicationOrFallback(int $cardId, string $language): ?PublishedInfoCard
    {
        $variants = InfoCardVariant::query()
            ->with(['infoCard', 'latestVersion'])
            ->where('info_card_id', $cardId)
            ->whereHas('versions')
            ->get()
            ->keyBy('language');

        foreach (array_unique([$language, ...self::FALLBACK_LANGUAGES]) as $candidate) {
            $variant = $variants->get($candidate);

            if ($variant?->latestVersion !== null) {
                return $this->describe($variant->latestVersion->setRelation('variant', $variant));
            }
        }

        return null;
    }

    /**
     * Whether a version after $sinceVersion up to the latest one of this language was published as a relevant change.
     * Editorial publications (is_relevant_change false) do not count.
     */
    public function hasRelevantChangeSince(int $cardId, string $language, int $sinceVersion): bool
    {
        return InfoCardVersion::query()
            ->whereHas('variant', fn ($variant) => $variant->where('info_card_id', $cardId)->where('language', $language))
            ->where('version', '>', $sinceVersion)
            ->where('is_relevant_change', true)
            ->exists();
    }

    /**
     * Whether $versionId is a published version of this card in this language (current or earlier).
     */
    public function isVersionOf(int $versionId, int $cardId, string $language): bool
    {
        return InfoCardVersion::query()
            ->whereKey($versionId)
            ->whereHas('variant', fn ($variant) => $variant->where('info_card_id', $cardId)->where('language', $language))
            ->exists();
    }

    /**
     * The latest publication of one language with the variant row locked until the end of the surrounding transaction,
     * so a publication of that language waits (it locks the same row) and the answer stays current while writing.
     */
    public function lockLatestPublication(int $cardId, string $language): ?PublishedInfoCard
    {
        $variant = InfoCardVariant::query()
            ->where('info_card_id', $cardId)
            ->where('language', $language)
            ->lockForUpdate()
            ->first();

        return $variant === null ? null : $this->latestPublication($cardId, $language);
    }

    public function latestPublication(int $cardId, string $language): ?PublishedInfoCard
    {
        $version = $this->latestVersion($cardId, $language);

        return $version ? $this->describe($version) : null;
    }

    /**
     * Every published version of one language, newest first (content history for CRM management and #789).
     *
     * @return list<PublishedInfoCard>
     */
    public function versionHistory(int $cardId, string $language): array
    {
        $variant = $this->variant($cardId, $language);

        if ($variant === null) {
            return [];
        }

        return $variant->versions->map(function (InfoCardVersion $version) use ($variant) {
            $version->setRelation('variant', $variant);

            return $this->describe($version);
        })->all();
    }

    /**
     * HTML of the latest publication with the current template; null when the language has no publication.
     *
     * @throws InfoCardUnreadableException
     */
    public function html(int $cardId, string $language): ?string
    {
        $version = $this->latestVersion($cardId, $language);

        return $version ? $this->renderer->versionHtml($version) : null;
    }

    /**
     * @throws InfoCardUnreadableException
     */
    public function pdf(int $cardId, string $language): ?string
    {
        $html = $this->html($cardId, $language);

        return $html === null ? null : $this->renderer->pdf($html);
    }

    public function termsUrl(): string
    {
        return GeneralTermsLink::url();
    }

    private function latestVersion(int $cardId, string $language): ?InfoCardVersion
    {
        $variant = $this->variant($cardId, $language);

        return $variant?->latestVersion?->setRelation('variant', $variant);
    }

    private function variant(int $cardId, string $language): ?InfoCardVariant
    {
        return InfoCardVariant::query()
            ->with(['infoCard', 'latestVersion', 'versions'])
            ->where('info_card_id', $cardId)
            ->where('language', $language)
            ->first();
    }

    private function describe(InfoCardVersion $version): PublishedInfoCard
    {
        $variant = $version->variant;
        $unreadable = $version->contentIsUnreadable();

        return new PublishedInfoCard(
            cardId: $variant->info_card_id,
            cardName: $variant->infoCard->name,
            template: $variant->infoCard->template->value,
            language: $variant->language,
            versionId: $version->id,
            version: $version->version,
            publishedAt: $version->published_at,
            isRelevantChange: $version->is_relevant_change,
            content: $unreadable ? null : SafeHtml::clean($version->content),
            contentUnreadable: $unreadable,
        );
    }
}
