<?php

use App\Enums\PipelineStage;
use App\Models\Clinic;
use App\Models\ClinicDepartment;
use App\Models\DocumentType;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Resource;
use App\Models\ResourceOrderItem;
use App\Models\SalesLead;
use Database\Seeders\TestSeeder;
use Illuminate\Support\Arr;
use Webkul\Activity\Models\Activity;
use Webkul\Activity\Models\File as ActivityFile;
use Webkul\Contact\Models\Person;

/*
 * Contract with the patient portal (repository privateforms). The files in tests/fixtures/patient-portal list the
 * fields its pages read. A failure here means the portal breaks on this change: first adapt and release the portal,
 * then change the fixture. privateforms keeps an identical copy in tests/Fixtures/crm (CrmContractTest).
 */

beforeEach(function () {
    $this->seed(TestSeeder::class);
    config(['api.keys' => ['test-api-key']]);

    $this->person = Person::factory()->create(['keycloak_user_id' => 'kc-portal-contract']);
    $salesLead = SalesLead::factory()->create();
    $salesLead->persons()->attach($this->person->id);

    $this->order = Order::factory()->create([
        'sales_lead_id'        => $salesLead->id,
        'pipeline_stage_id'    => PipelineStage::ORDER_INGEPLAND->id(),
        'first_examination_at' => now()->addDay(),
    ]);
});

function expectPortalFields(string $endpoint): void
{
    $contract = json_decode(file_get_contents(base_path("tests/fixtures/patient-portal/{$endpoint}.json")), true);

    $item = test()->getJson("/api/patient/kc-portal-contract/{$endpoint}", ['X-API-KEY' => 'test-api-key'])
        ->assertOk()
        ->json('data.0');

    expect($item)->toBeArray();

    $missing = array_diff(array_keys(Arr::dot($contract['data'][0])), array_keys(Arr::dot($item)));

    expect(array_values($missing))->toBe([], "The patient portal reads these fields of {$endpoint}, but the API no longer sends them.");
}

it('sends every appointment field the patient portal reads', function () {
    $resource = Resource::factory()->create([
        'clinic_id'            => Clinic::factory()->create()->id,
        'clinic_department_id' => ClinicDepartment::factory()->create()->id,
    ]);
    $item = OrderItem::factory()->create(['order_id' => $this->order->id, 'person_id' => $this->person->id]);
    ResourceOrderItem::factory()->create([
        'orderitem_id' => $item->id,
        'resource_id'  => $resource->id,
        'from'         => now()->addDay(),
        'to'           => now()->addDay()->addHour(),
    ]);
    // Order observers recalculate the status; force an API-visible one.
    $this->order->refresh()->update(['pipeline_stage_id' => PipelineStage::ORDER_INGEPLAND->id()]);

    expectPortalFields('appointments');
});

it('sends every document field the patient portal reads', function () {
    $activity = Activity::query()->create([
        'title'            => 'MRI uitslag knie',
        'type'             => 'file',
        'is_done'          => 1,
        'order_id'         => $this->order->id,
        'document_type_id' => DocumentType::factory()->create(['show_in_patient_portal' => true])->id,
    ]);
    $activity->portalPersons()->attach($this->person->id);
    ActivityFile::query()->create([
        'name'        => 'mri-knie-uitslag.pdf',
        'path'        => 'activities/'.$activity->id.'/mri-knie-uitslag.pdf',
        'activity_id' => $activity->id,
    ]);

    expectPortalFields('documents');
});
