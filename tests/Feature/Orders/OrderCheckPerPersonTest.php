<?php

use App\Enums\ProductReports;
use App\Models\DocumentType;
use App\Models\Order;
use App\Models\OrderCheck;
use App\Models\OrderItem;
use App\Models\PartnerProduct;
use App\Services\OrderCheckService;
use Database\Seeders\TestSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Webkul\Activity\Models\Activity;
use Webkul\Contact\Models\Person;
use Webkul\Product\Models\Product;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(TestSeeder::class);
    $this->service = app(OrderCheckService::class);
});

test('creates separate checks per person when both have products with same reporting type', function () {
    $order = Order::factory()->create();
    $product = Product::factory()->create();

    PartnerProduct::factory()->create([
        'product_id' => $product->id,
        'reporting'  => [ProductReports::LAB_1->value],
        'active'     => true,
    ]);

    $person1 = Person::factory()->create(['first_name' => 'Jan', 'last_name' => 'Jansen', 'is_active' => true]);
    $person2 = Person::factory()->create(['first_name' => 'Marie', 'last_name' => 'Peters', 'is_active' => true]);

    OrderItem::factory()->create([
        'order_id'   => $order->id,
        'product_id' => $product->id,
        'person_id'  => $person1->id,
    ]);
    OrderItem::factory()->create([
        'order_id'   => $order->id,
        'product_id' => $product->id,
        'person_id'  => $person2->id,
    ]);

    $this->service->updatePartnerProductChecks($order->fresh());

    $checks = OrderCheck::where('order_id', $order->id)
        ->where('removable', false)
        ->pluck('name');

    expect($checks)->toContain('Partner product rapportage: Laboratoriumuitslag — Jan Jansen')
        ->and($checks)->toContain('Partner product rapportage: Laboratoriumuitslag — Marie Peters')
        ->and($checks->count())->toBe(2);
});

test('creates a single check named after the person of the order item', function () {
    $order = Order::factory()->create();
    $product = Product::factory()->create();
    $person = Person::factory()->create(['first_name' => 'Els', 'last_name' => 'Bakker', 'is_active' => true]);

    PartnerProduct::factory()->create([
        'product_id' => $product->id,
        'reporting'  => [ProductReports::RAD_MRI->value],
        'active'     => true,
    ]);

    OrderItem::factory()->create([
        'order_id'   => $order->id,
        'product_id' => $product->id,
        'person_id'  => $person->id,
    ]);

    $this->service->updatePartnerProductChecks($order->fresh());

    $checks = OrderCheck::where('order_id', $order->id)
        ->where('removable', false)
        ->pluck('name');

    expect($checks)->toContain('Partner product rapportage: Radiologie MRI — '.$person->name)
        ->and($checks->count())->toBe(1);
});

test('replaces the check when the order item moves to another person', function () {
    $order = Order::factory()->create();
    $product = Product::factory()->create();

    PartnerProduct::factory()->create([
        'product_id' => $product->id,
        'reporting'  => [ProductReports::CARDIO_1->value],
        'active'     => true,
    ]);

    $person = Person::factory()->create(['first_name' => 'Klaas', 'last_name' => 'Vos', 'is_active' => true]);

    $item = OrderItem::factory()->create([
        'order_id'   => $order->id,
        'product_id' => $product->id,
        'person_id'  => $person->id,
    ]);

    $this->service->updatePartnerProductChecks($order->fresh());

    expect(OrderCheck::where('order_id', $order->id)->count())->toBe(1);

    // Move the order item to another person
    $other = Person::factory()->create(['first_name' => 'Piet', 'last_name' => 'Smit', 'is_active' => true]);
    $item->person_id = $other->id;
    $item->saveQuietly();

    $this->service->updatePartnerProductChecks($order->fresh());

    $checks = OrderCheck::where('order_id', $order->id)->where('removable', false)->pluck('name');
    expect($checks)->toContain('Partner product rapportage: Cardiologie — '.$other->name)
        ->not->toContain('Partner product rapportage: Cardiologie — '.$person->name)
        ->and($checks->count())->toBe(1);
});

test('report upload succeeds without selecting checks', function () {
    $user = makeUser();
    $this->actingAs($user, 'user');

    $order = Order::factory()->create();

    $file = UploadedFile::fake()->create('rapport.pdf', 100, 'application/pdf');

    $response = $this->post(
        route('admin.orders.report-upload.store', $order->id),
        ['files'  => [$file], 'document_type_id' => DocumentType::factory()->create()->id],
        ['Accept' => 'application/json']
    );

    $response->assertOk()
        ->assertJsonPath('message', 'Rapportage succesvol geüpload.');

    expect(Activity::where('order_id', $order->id)->value('clinic_id'))->toBeNull();
});

test('report upload without document type gets the fallback type', function () {
    $this->actingAs(makeUser(), 'user');

    $order = Order::factory()->create();

    $this->post(
        route('admin.orders.report-upload.store', $order->id),
        ['files'  => [UploadedFile::fake()->create('rapport.pdf', 100, 'application/pdf')]],
        ['Accept' => 'application/json']
    )->assertOk();

    expect(Activity::where('order_id', $order->id)->value('document_type_id'))
        ->toBe(DocumentType::fallbackId());
});

test('report upload with checks marks them done', function () {
    $user = makeUser();
    $this->actingAs($user, 'user');

    $order = Order::factory()->create();

    $check = OrderCheck::create([
        'order_id'  => $order->id,
        'name'      => 'Partner product rapportage: Radiologie MRI — Test Person',
        'done'      => false,
        'removable' => false,
    ]);

    $file = UploadedFile::fake()->create('rapport.pdf', 100, 'application/pdf');

    $response = $this->post(
        route('admin.orders.report-upload.store', $order->id),
        [
            'files'            => [$file],
            'check_ids'        => [$check->id],
            'document_type_id' => DocumentType::factory()->create()->id,
        ],
        ['Accept' => 'application/json']
    );

    $response->assertOk()
        ->assertJsonPath('message', 'Rapportage succesvol geüpload en checks afgevinkt.');

    expect($check->fresh()->done)->toBeTrue();
});
