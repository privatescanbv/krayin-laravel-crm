<?php

namespace App\Listeners;

use App\Events\OrderMarkedAsSent;
use App\Services\InfoCards\OrderInfoCardService;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Ticket #282: when an order is confirmed (combined or for the last person), link the selected info cards. A failure
 * never blocks the confirmation; the log holds ids only.
 */
class AttachInfoCardsToOrder
{
    public function __construct(private readonly OrderInfoCardService $orderInfoCards) {}

    public function handle(OrderMarkedAsSent $event): void
    {
        try {
            $this->orderInfoCards->attachAutomatically($event->order, $event->userId);
        } catch (Throwable $e) {
            Log::error('Infokaarten koppelen bij orderbevestiging mislukt', [
                'order_id'  => $event->order->id,
                'user_id'   => $event->userId,
                'exception' => $e::class,
            ]);
        }
    }
}
