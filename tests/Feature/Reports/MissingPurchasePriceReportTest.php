<?php

use App\Enums\OrderItemStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PartnerProduct;
use App\Models\PurchasePrice;
use App\Models\ResourceType;
use Illuminate\Testing\TestResponse;
use Webkul\Product\Models\Product;
use Webkul\User\Models\Role;

beforeEach(function () {
    $this->actingAs(makeUser(['role_id' => Role::factory()->create(['permission_type' => 'all'])->id]), 'user');

    $resourceType = ResourceType::factory()->create(['name' => 'Artsen']);
    $this->product = Product::factory()->create(['resource_type_id' => $resourceType->id]);
    PartnerProduct::factory()->create(['product_id' => $this->product->id, 'resource_type_id' => $resourceType->id]);
});

function orderWithWonLineWithoutPurchasePrice(Product $product, float $linePrice, array $orderAttributes = []): Order
{
    $order = Order::factory()->create($orderAttributes);
    $item = OrderItem::factory()->create([
        'order_id'    => $order->id,
        'product_id'  => $product->id,
        'status'      => OrderItemStatus::WON->value,
        'total_price' => $linePrice,
    ]);

    // the item copies the partner product's purchase price on creation; this line must have none
    PurchasePrice::query()->whereMorphedTo('priceable', $item)->delete();

    return $order;
}

function missingPurchasePriceReport(array $filters = []): TestResponse
{
    return test()->getJson(
        route('admin.reports.missing-purchase-prices.index', ['filters' => $filters]),
        ['X-Requested-With' => 'XMLHttpRequest'],
    )->assertOk();
}

test('orders from the Sugar CRM import are included by default', function () {
    $sugarOrder = orderWithWonLineWithoutPurchasePrice($this->product, 200, ['external_id' => 'sugar-order']);

    expect(getDatagridIds(missingPurchasePriceReport()))->toContain($sugarOrder->id);
});

test('the report page sets visible default filters: plannable and a line price from 150 euro', function () {
    $this->get(route('admin.reports.missing-purchase-prices.index'))
        ->assertOk()
        ->assertSee(':default-filters="{ plannable: [\'Ja\'], line_price: [[\'150\', \'\']] }"', false);
});

test('the plannable filter leaves out lines that cannot be planned, and without it they are included', function () {
    $otherType = ResourceType::factory()->create(['name' => 'Other']);
    $unplannableProduct = Product::factory()->create(['resource_type_id' => $otherType->id]);
    PartnerProduct::factory()->create(['product_id' => $unplannableProduct->id, 'resource_type_id' => $otherType->id]);

    $plannable = orderWithWonLineWithoutPurchasePrice($this->product, 200);
    $unplannable = orderWithWonLineWithoutPurchasePrice($unplannableProduct, 200);

    $filtered = getDatagridIds(missingPurchasePriceReport(['plannable' => ['Ja']]));
    $unfiltered = getDatagridIds(missingPurchasePriceReport());

    expect($filtered)->toContain($plannable->id)
        ->and($filtered)->not->toContain($unplannable->id)
        ->and($unfiltered)->toContain($plannable->id, $unplannable->id);
});

test('the line price filter keeps lines from the threshold and leaves out cheaper ones', function () {
    $cheap = orderWithWonLineWithoutPurchasePrice($this->product, 149.99);
    $atThreshold = orderWithWonLineWithoutPurchasePrice($this->product, 150);

    $ids = getDatagridIds(missingPurchasePriceReport(['line_price' => [['150', '']]]));

    expect($ids)->toContain($atThreshold->id)
        ->and($ids)->not->toContain($cheap->id);
});

test('without a line price filter cheap lines are included', function () {
    $cheap = orderWithWonLineWithoutPurchasePrice($this->product, 20);

    expect(getDatagridIds(missingPurchasePriceReport()))->toContain($cheap->id);
});

test('a chosen line price filter replaces the default minimum', function () {
    $cheap = orderWithWonLineWithoutPurchasePrice($this->product, 20);
    $expensive = orderWithWonLineWithoutPurchasePrice($this->product, 500);

    $ids = getDatagridIds(missingPurchasePriceReport(['line_price' => [['0', '100']]]));

    expect($ids)->toContain($cheap->id)
        ->and($ids)->not->toContain($expensive->id);
});
