<?php

namespace App\Http\Controllers\Admin\Planning;

use App\Http\Controllers\Controller;
use App\Models\OrderItem;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OrderItemPlanningController extends Controller
{
    public function show(Request $request, int $orderItemId): View
    {
        $orderItem = OrderItem::with(['product.partnerProducts', 'order'])->findOrFail($orderItemId);

        $defaultResourceTypeId = $orderItem->product?->resource_type_id;
        $defaultClinicId = $orderItem->order?->clinic_id ?? null;

        return view('admin::planning.order_item', [
            'orderItem'            => $orderItem,
            'defaultResourceTypeId'=> $defaultResourceTypeId,
            'defaultClinicId'      => $defaultClinicId,
        ]);
    }
}
