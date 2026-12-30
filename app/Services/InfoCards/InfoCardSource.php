<?php

namespace App\Services\InfoCards;

use App\Models\InfoCardVariant;
use App\Models\InfoCardVersion;
use App\Models\Order;
use App\Support\GeneralTermsLink;
use App\Support\SafeHtml;
use Illuminate\Support\Facades\DB;

/**
 * The CRM source of info cards for the patient portal (ticket #282; the API, read registration and change indication
 * are built in #789 on top of this, no route here). Always the latest publication in the requested language: a later
 * publication also counts for orders that were linked earlier, drafts never. A language without publication gives no
 * variant; falling back to another language is up to #789.
 */
class InfoCardSource
{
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
