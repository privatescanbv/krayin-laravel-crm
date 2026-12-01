<?php

use App\Enums\ActivityType;
use App\Enums\Departments;
use App\Models\Department;
use App\Models\DocumentType;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Webkul\Activity\Models\Activity;
use Webkul\User\Models\Group;
use Webkul\User\Models\User;

uses(RefreshDatabase::class);

test('file activity store persists order_id and sales_lead_id from multipart request', function () {
    $roleId = DB::table('roles')->insertGetId([
        'name'            => 'Tester',
        'description'     => 'Test role',
        'permission_type' => 'all',
        'permissions'     => json_encode([]),
        'created_at'      => now(),
        'updated_at'      => now(),
    ]);

    $userId = DB::table('users')->insertGetId([
        'first_name' => 'Test',
        'last_name'  => 'User',
        'email'      => 'order-file-act@example.com',
        'password'   => bcrypt('secret'),
        'status'     => 1,
        'role_id'    => $roleId,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $user = User::find($userId);
    $this->actingAs($user, 'user');

    $order = Order::factory()->create();

    $department = Department::create(['name' => Departments::PRIVATESCAN->value]);
    $group = Group::create([
        'name'          => 'Privatescan',
        'department_id' => $department->id,
    ]);

    $file = UploadedFile::fake()->create('scan.pdf', 12, 'application/pdf');
    $documentType = DocumentType::factory()->create();

    $response = $this->post(route('admin.activities.store'), [
        'type'                => 'file',
        'group_id'            => (string) $group->id,
        'order_id'            => (string) $order->id,
        'sales_lead_id'       => (string) $order->sales_lead_id,
        'title'               => 'Testbestand',
        'comment'             => 'Omschrijving',
        'file'                => $file,
        'document_type_id'    => (string) $documentType->id,
        'publish_to_portal'   => '0',
    ], [
        'Accept'           => 'application/json',
        'X-Requested-With' => 'XMLHttpRequest',
    ]);

    $response->assertSuccessful();

    $activity = Activity::query()
        ->where('type', ActivityType::FILE)
        ->where('order_id', $order->id)
        ->first();

    expect($activity)->not->toBeNull()
        ->and($activity->sales_lead_id)->toBe($order->sales_lead_id);
});

test('file activity store rejects the to_migrate document type for new files', function () {
    $user = User::find(DB::table('users')->insertGetId([
        'first_name' => 'Test', 'last_name' => 'User', 'email' => 'to-migrate@example.com',
        'password'   => bcrypt('secret'), 'status' => 1,
        'role_id'    => DB::table('roles')->insertGetId([
            'name'        => 'Tester', 'description' => 'Test role', 'permission_type' => 'all',
            'permissions' => json_encode([]), 'created_at' => now(), 'updated_at' => now(),
        ]),
        'created_at' => now(), 'updated_at' => now(),
    ]));
    $this->actingAs($user, 'user');

    $toMigrate = DocumentType::findByKey(DocumentType::KEY_TO_MIGRATE);

    $this->postJson(route('admin.activities.store'), [
        'type'             => 'file',
        'order_id'         => (string) Order::factory()->create()->id,
        'file'             => UploadedFile::fake()->create('scan.pdf', 12, 'application/pdf'),
        'document_type_id' => (string) $toMigrate->id,
    ])->assertStatus(422)->assertJsonValidationErrors('document_type_id');
});

test('file upload without document type gets the fallback type and logs a warning', function () {
    Storage::fake();
    Log::spy();
    $this->actingAs(makeUser(), 'user');

    $order = Order::factory()->create();

    $this->postJson(route('admin.activities.store'), [
        'type'     => 'file',
        'order_id' => (string) $order->id,
        'title'    => 'Bijlage',
        'file'     => UploadedFile::fake()->create('bijlage.pdf', 12, 'application/pdf'),
    ], ['X-Requested-With' => 'XMLHttpRequest'])->assertSuccessful();

    expect(Activity::where('order_id', $order->id)->where('type', ActivityType::FILE)->value('document_type_id'))
        ->toBe(DocumentType::fallbackId());

    Log::shouldHaveReceived('warning')
        ->withArgs(fn (string $message, array $context = []) => str_contains($message, 'without document_type_id')
            && $context['route'] === 'admin.activities.store'
            && $context['order_id'] === $order->id)
        ->once();
});

test('the order confirmation screen uploads files as financial documents', function () {
    $this->actingAs(makeUser(), 'user');

    $financialId = DocumentType::idForKey(DocumentType::KEY_FINANCIAL);

    $this->get(route('admin.orders.confirm', Order::factory()->create()->id))
        ->assertOk()
        ->assertSee("formData.append('document_type_id', '{$financialId}');", false);
});
