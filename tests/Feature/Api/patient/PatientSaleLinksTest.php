<?php

use App\Enums\PipelineStage;
use App\Models\Department;
use App\Models\DocumentType;
use App\Models\Order;
use App\Models\SalesLead;
use Database\Seeders\TestSeeder;
use Webkul\Activity\Models\Activity;
use Webkul\Activity\Models\File as ActivityFile;
use Webkul\Contact\Models\Person;

/*
 * Tickets PatientPortaal 03 (sale_id filter + sale link on appointments and documents) and 08 (document seen status).
 */

beforeEach(function () {
    $this->seed(TestSeeder::class);
    config(['api.keys' => ['test-api-key']]);
    $this->headers = ['X-API-KEY' => 'test-api-key'];

    $this->person = Person::factory()->create(['keycloak_user_id' => 'kc-sale-links']);
    $this->saleA = SalesLead::factory()->create(['name' => 'Jan de Vries en Anna de Vries', 'department_id' => Department::findPrivateScanId()]);
    $this->saleB = SalesLead::factory()->create(['name' => 'Hernia']);
    $this->saleA->persons()->attach($this->person->id);
    $this->saleB->persons()->attach($this->person->id);
});

function publishedDocument(Person $person, array $attributes): ActivityFile
{
    $activity = Activity::query()->create(array_merge([
        'title'            => 'Uitslag',
        'type'             => 'file',
        'is_done'          => 1,
        'document_type_id' => DocumentType::factory()->create(['show_in_patient_portal' => true])->id,
    ], $attributes));
    $activity->portalPersons()->attach($person->id);

    return ActivityFile::query()->create(['name' => 'uitslag.pdf', 'path' => "activities/{$activity->id}/uitslag.pdf", 'activity_id' => $activity->id]);
}

function appointmentOrder(SalesLead $sale): Order
{
    return Order::factory()->create([
        'sales_lead_id'        => $sale->id,
        'pipeline_stage_id'    => PipelineStage::ORDER_WACHTEN_UITVOERING->id(),
        'first_examination_at' => now()->addDay(),
    ]);
}

it('filters appointments on sale_id and links each appointment to its sale', function () {
    $orderA = appointmentOrder($this->saleA);
    appointmentOrder($this->saleB);

    $this->getJson("/api/patient/kc-sale-links/appointments?sale_id={$this->saleA->id}", $this->headers)
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', 'order-'.$orderA->id)
        ->assertJsonPath('data.0.sale', ['id' => (string) $this->saleA->id, 'label' => 'Privatescan']);
});

it('filters documents on sale_id, directly on the sale or via one of its orders', function () {
    $onSale = publishedDocument($this->person, ['sales_lead_id' => $this->saleA->id]);
    $onOrder = publishedDocument($this->person, ['order_id' => Order::factory()->create(['sales_lead_id' => $this->saleA->id])->id]);
    publishedDocument($this->person, ['sales_lead_id' => $this->saleB->id]);

    $response = $this->getJson("/api/patient/kc-sale-links/documents?sale_id={$this->saleA->id}", $this->headers)
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.sale', ['id' => (string) $this->saleA->id, 'label' => 'Privatescan']);

    expect(collect($response->json('data'))->pluck('id')->sort()->values()->all())->toBe([$onSale->id, $onOrder->id]);
});

it('returns nothing for a sale_id of another patient', function () {
    $foreignSale = SalesLead::factory()->create();
    $other = Person::factory()->create();
    publishedDocument($other, ['sales_lead_id' => $foreignSale->id]);
    appointmentOrder($foreignSale);

    $this->getJson("/api/patient/kc-sale-links/documents?sale_id={$foreignSale->id}", $this->headers)->assertOk()->assertJsonCount(0, 'data');
    $this->getJson("/api/patient/kc-sale-links/appointments?sale_id={$foreignSale->id}", $this->headers)->assertOk()->assertJsonCount(0, 'data');
});

it('marks a document as seen once, without a download doing so', function () {
    $file = publishedDocument($this->person, ['sales_lead_id' => $this->saleA->id]);

    $this->getJson('/api/patient/kc-sale-links/documents', $this->headers)->assertJsonPath('data.0.is_read', false);

    $this->postJson("/api/patient/kc-sale-links/documents/{$file->id}/read", [], $this->headers)->assertNoContent();
    $firstSeenAt = $file->activity->portalPersons()->first()->pivot->seen_at;

    $this->travel(1)->hour();
    $this->postJson("/api/patient/kc-sale-links/documents/{$file->id}/read", [], $this->headers)->assertNoContent();

    expect($file->activity->portalPersons()->first()->pivot->seen_at)->toEqual($firstSeenAt);
    $this->getJson('/api/patient/kc-sale-links/documents', $this->headers)->assertJsonPath('data.0.is_read', true);
});

it('404s when marking a document of another patient or an unpublished one as seen', function () {
    $foreign = publishedDocument(Person::factory()->create(), []);
    $unpublished = publishedDocument($this->person, []);
    $unpublished->activity->portalPersons()->detach();

    $this->postJson("/api/patient/kc-sale-links/documents/{$foreign->id}/read", [], $this->headers)->assertNotFound();
    $this->postJson("/api/patient/kc-sale-links/documents/{$unpublished->id}/read", [], $this->headers)->assertNotFound();
    $this->postJson('/api/patient/kc-sale-links/documents/999999/read', [], $this->headers)->assertNotFound();
});
