<?php

namespace App\Services\InfoCards;

use App\Enums\PreferredLanguage;
use App\Models\InfoCard;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Webkul\Product\Models\ProductGroup;

/**
 * Chooses the info cards for an order (ticket #282, reusable for #789). Per order line (not lost or incorrect):
 * cards linked to the product itself, else those of its product group, else of each parent group up to the top. It
 * stops at the first level with a card that has at least one published language; levels are never combined. A card
 * found through several lines is selected once. Warnings never block anything.
 */
class InfoCardSelector
{
    public const DEFAULT_LANGUAGE = 'nl';

    public function forOrder(Order $order): InfoCardSelection
    {
        $items = $order->orderItems()->notLost()->with(['product', 'person'])->get()
            ->filter(fn (OrderItem $item) => $item->product !== null);

        $groups = ProductGroup::query()->get(['id', 'parent_id', 'name'])->keyBy('id');
        $levelsPerItem = $items->mapWithKeys(fn (OrderItem $item) => [$item->id => $this->levels($item, $groups)]);

        [$cards, $levelsPerItem] = $this->withLinkedCards($levelsPerItem);
        $selection = new InfoCardSelection;

        foreach ($items as $item) {
            $this->selectForItem($item, $levelsPerItem[$item->id], $cards, $selection);
        }

        return $selection;
    }

    /**
     * @param  list<array{label: string, type: string, id: int, card_ids: list<int>}>  $levels
     * @param  Collection<int, InfoCard>  $cards
     */
    private function selectForItem(OrderItem $item, array $levels, Collection $cards, InfoCardSelection $selection): void
    {
        $productName = $item->product->name ?? ('product #'.$item->product_id);

        foreach ($levels as $level) {
            $linked = collect($level['card_ids'])->map(fn (int $id) => $cards->get($id))->filter();
            [$published, $draftOnly] = $linked->partition(fn (InfoCard $card) => $card->isPublished());

            foreach ($draftOnly as $card) {
                $selection->warn(
                    InfoCardSelection::WARNING_DRAFT_ONLY,
                    "Voor {$productName} is van infokaart \"{$card->name}\" alleen een concept beschikbaar."
                );
            }

            if ($published->isEmpty()) {
                continue;
            }

            $language = $item->person?->preferred_language?->value ?? self::DEFAULT_LANGUAGE;

            foreach ($published as $card) {
                $selection->add($card, $level['label']);

                if ($card->variantFor($language)?->latestVersion === null) {
                    $languageLabel = strtolower(PreferredLanguage::from($language)->label());
                    $personName = $item->person?->name ?? 'de patiënt';
                    $selection->warn(
                        InfoCardSelection::WARNING_MISSING_LANGUAGE,
                        "Infokaart \"{$card->name}\" heeft geen gepubliceerde {$languageLabel} versie voor {$personName}."
                    );
                }
            }

            return;
        }

        $selection->warn(InfoCardSelection::WARNING_NO_CARD, "Geen infokaart gevonden voor {$productName}.");
    }

    /**
     * The search path of one order line: the product, its group and every parent group. A loop in the group tree or a
     * missing parent ends the path instead of looping forever.
     *
     * @param  Collection<int, ProductGroup>  $groups
     * @return list<array{label: string, type: string, id: int, card_ids?: list<int>}>
     */
    private function levels(OrderItem $item, Collection $groups): array
    {
        $levels = [['label' => 'product '.($item->product->name ?? '#'.$item->product_id), 'type' => 'product', 'id' => (int) $item->product_id]];
        $visited = [];
        $groupId = $item->product->product_group_id;

        while ($groupId !== null && $groups->has($groupId) && ! isset($visited[$groupId])) {
            $visited[$groupId] = true;
            $group = $groups->get($groupId);
            $levels[] = ['label' => 'productgroep '.$group->name, 'type' => 'group', 'id' => (int) $group->id];
            $groupId = $group->parent_id !== null ? (int) $group->parent_id : null;
        }

        return $levels;
    }

    /**
     * Loads every card linked to a level on any search path in a few queries and adds the card ids to each level.
     *
     * @param  Collection<int, list<array{label: string, type: string, id: int}>>  $levelsPerItem
     * @return array{0: Collection<int, InfoCard>, 1: Collection<int, list<array{label: string, type: string, id: int, card_ids: list<int>}>>}
     */
    private function withLinkedCards(Collection $levelsPerItem): array
    {
        $all = $levelsPerItem->flatten(1);
        $productIds = $all->where('type', 'product')->pluck('id')->unique()->values();
        $groupIds = $all->where('type', 'group')->pluck('id')->unique()->values();

        $productLinks = DB::table('info_card_product')->whereIn('product_id', $productIds)->get()->groupBy('product_id');
        $groupLinks = DB::table('info_card_product_group')->whereIn('product_group_id', $groupIds)->get()->groupBy('product_group_id');

        $levelsPerItem = $levelsPerItem->map(fn (array $levels) => array_map(function (array $level) use ($productLinks, $groupLinks) {
            $links = $level['type'] === 'product' ? $productLinks->get($level['id']) : $groupLinks->get($level['id']);
            $level['card_ids'] = collect($links)->pluck('info_card_id')->map(fn ($id) => (int) $id)->sort()->values()->all();

            return $level;
        }, $levels));

        $cardIds = $levelsPerItem->flatten(1)->pluck('card_ids')->flatten()->unique()->values();

        $cards = InfoCard::query()->with('variants.latestVersion')->whereIn('id', $cardIds)->orderBy('name')->get()->keyBy('id');

        return [$cards, $levelsPerItem];
    }
}
