<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\InfoCards\OrderInfoCardRequest;
use App\Models\InfoCard;
use App\Models\Order;
use App\Services\InfoCards\OrderInfoCardService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Webkul\Admin\Http\Controllers\Controller;

/**
 * Adding and removing info cards on an order by hand (ticket #282). Allowed for whoever may edit the order (ACL
 * orders.edit); every change is a line in the logbook of the order.
 */
class OrderInfoCardController extends Controller
{
    public function __construct(private readonly OrderInfoCardService $orderInfoCards) {}

    public function store(OrderInfoCardRequest $request, int $orderId): RedirectResponse
    {
        $order = Order::findOrFail($orderId);
        $card = InfoCard::findOrFail((int) $request->validated('info_card_id'));

        try {
            $this->orderInfoCards->attach($order, $card, (int) auth()->guard('user')->id());
        } catch (ValidationException $e) {
            return $this->backToSection($orderId)->withErrors($e->errors())->withInput();
        }

        return $this->backToSection($orderId)->with('success', 'Infokaart toegevoegd.');
    }

    public function destroy(int $orderId, int $infoCardId): RedirectResponse
    {
        $order = Order::findOrFail($orderId);
        $card = InfoCard::findOrFail($infoCardId);

        $this->orderInfoCards->detach($order, $card, (int) auth()->guard('user')->id());

        return $this->backToSection($orderId)->with('success', 'Infokaart verwijderd.');
    }

    private function backToSection(int $orderId): RedirectResponse
    {
        return redirect()->to(route('admin.orders.view', $orderId).'#infokaarten');
    }
}
