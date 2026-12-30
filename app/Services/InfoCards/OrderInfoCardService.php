<?php

namespace App\Services\InfoCards;

use App\Models\InfoCard;
use App\Models\Order;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Webkul\Activity\Repositories\ActivityRepository;

/**
 * The relation between an order and info cards (ticket #282). Only the relation is stored: never a version or a
 * language, so the latest publication stays leading. Every link and unlink is a system activity in the logbook of the
 * order, written in the same transaction (a rollback leaves no line).
 */
class OrderInfoCardService
{
    public const SOURCE_AUTOMATIC = 'automatic';

    public const SOURCE_MANUAL = 'manual';

    public const MESSAGE_ALREADY_LINKED = 'Deze infokaart is al aan de order gekoppeld.';

    public const MESSAGE_NOT_PUBLISHED = 'Deze infokaart heeft nog geen gepubliceerde taal en kan niet worden toegevoegd.';

    public function __construct(
        private readonly InfoCardSelector $selector,
        private readonly ActivityRepository $activityRepository,
    ) {}

    /**
     * Links the selected cards when an order is confirmed. Runs once per order: confirming again never adds a card that
     * was removed, and two confirmations at the same time give one link per card.
     */
    public function attachAutomatically(Order $order, ?int $userId): void
    {
        DB::transaction(function () use ($order, $userId): void {
            $claimed = DB::table('order_info_card_selections')->insertOrIgnore([
                'order_id'    => $order->id,
                'selected_by' => $userId,
                'selected_at' => now('UTC')->format('Y-m-d H:i:s'),
            ]) === 1;

            if (! $claimed) {
                return;
            }

            foreach ($this->selector->forOrder($order)->cards() as ['card' => $card]) {
                $this->link($order, $card, self::SOURCE_AUTOMATIC, $userId);
            }
        });
    }

    public function hasAutomaticSelection(Order $order): bool
    {
        return DB::table('order_info_card_selections')->where('order_id', $order->id)->exists();
    }

    /**
     * What the order shows: the linked cards and, until the first confirmation, the cards the products select that are
     * not linked yet, with the warnings.
     *
     * @return array{linked: Collection<int, InfoCard>, selected: list<array{card: InfoCard, found_via: list<string>}>, warnings: list<array{type: string, message: string}>, count: int}
     */
    public function overview(Order $order): array
    {
        $linked = $order->infoCards()->with('variants.latestVersion')->get();
        $selection = $this->hasAutomaticSelection($order) ? null : $this->selector->forOrder($order);
        $selected = collect($selection?->cards() ?? [])
            ->reject(fn (array $selected) => $linked->contains('id', $selected['card']->id))
            ->values()
            ->all();

        return [
            'linked'   => $linked,
            'selected' => $selected,
            'warnings' => $selection?->warnings() ?? [],
            'count'    => $linked->count() + count($selected),
        ];
    }

    public function attach(Order $order, InfoCard $card, int $userId): void
    {
        DB::transaction(function () use ($order, $card, $userId): void {
            if (! InfoCard::query()->whereKey($card->id)->published()->exists()) {
                throw ValidationException::withMessages(['info_card_id' => self::MESSAGE_NOT_PUBLISHED]);
            }

            if (! $this->link($order, $card, self::SOURCE_MANUAL, $userId)) {
                throw ValidationException::withMessages(['info_card_id' => self::MESSAGE_ALREADY_LINKED]);
            }
        });
    }

    public function detach(Order $order, InfoCard $card, int $userId): void
    {
        DB::transaction(function () use ($order, $card, $userId): void {
            $deleted = DB::table('order_info_cards')
                ->where('order_id', $order->id)
                ->where('info_card_id', $card->id)
                ->delete();

            if ($deleted === 0) {
                throw new NotFoundHttpException;
            }

            $this->log($order, $card, 'Infokaart verwijderd', self::SOURCE_MANUAL, $userId);
        });
    }

    /**
     * @return bool false when the card was already linked
     */
    private function link(Order $order, InfoCard $card, string $source, ?int $userId): bool
    {
        $inserted = DB::table('order_info_cards')->insertOrIgnore([
            'order_id'     => $order->id,
            'info_card_id' => $card->id,
            'source'       => $source,
            'added_by'     => $userId,
            'created_at'   => now('UTC')->format('Y-m-d H:i:s'),
        ]) === 1;

        if ($inserted) {
            $this->log($order, $card, 'Infokaart toegevoegd', $source, $userId);
        }

        return $inserted;
    }

    /**
     * Name as text (a later rename keeps the logbook readable) plus the id; never content.
     */
    private function log(Order $order, InfoCard $card, string $action, string $source, ?int $userId): void
    {
        $this->activityRepository->createSystem([
            'title'      => $action.': '.$card->name,
            'user_id'    => $userId,
            'order_id'   => $order->id,
            'additional' => [
                'info_card' => ['id' => $card->id, 'name' => $card->name],
                'source'    => $source,
            ],
        ]);
    }
}
