<?php

use App\Enums\ActivityType;
use App\Enums\PipelineStage;
use App\Models\Department;
use App\Models\DocumentType;
use App\Models\Order;
use App\Models\SalesLead;
use Database\Seeders\TestSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Webkul\Activity\Models\Activity;
use Webkul\Activity\Models\File as ActivityFile;
use Webkul\Activity\Repositories\ActivityRepository;
use Webkul\Contact\Models\Person;

/*
 * Ticket PatientPortaal 20: GET patient/{id}/sales/{saleId}/timeline, derived from status changes,
 * appointments and published reports.
 */

beforeEach(function () {
    $this->seed(TestSeeder::class);
    config(['api.keys' => ['test-api-key'], 'patient_portal.stubs_enabled' => false]);
    $this->headers = ['X-API-KEY' => 'test-api-key'];
    $this->person = Person::factory()->create(['keycloak_user_id' => 'kc-timeline']);
    $this->travelTo(Carbon::parse('2026-11-02 10:00:00'));
});

function timelineSale(Person $person, PipelineStage $stage, ?int $departmentId = null): SalesLead
{
    $sale = SalesLead::factory()->create([
        'name'              => 'Fictieve Patiënt',
        'pipeline_stage_id' => $stage->id(),
        'department_id'     => $departmentId ?? Department::findHerniaId(),
    ]);
    $sale->persons()->attach($person->id);

    return $sale;
}

function moveSaleStage(SalesLead $sale, PipelineStage $stage): void
{
    $sale->refresh()->update(['pipeline_stage_id' => $stage->id()]);
}

function timelineReport(Person $person, array $activity, ?string $type = DocumentType::KEY_REPORT, bool $publish = true): ActivityFile
{
    $activity = Activity::query()->create($activity + [
        'title'            => 'MRI uitslag knie',
        'type'             => ActivityType::FILE->value,
        'document_type_id' => $type === null ? DocumentType::query()->where('name', 'Beelden')->value('id') : DocumentType::idForKey($type),
        'is_done'          => 1,
    ]);

    if ($publish) {
        $activity->portalPersons()->attach($person->id);
    }

    return ActivityFile::query()->create(['name' => 'uitslag.pdf', 'path' => "activities/{$activity->id}/uitslag.pdf", 'activity_id' => $activity->id]);
}

function timelineOf(SalesLead $sale, array $headers, string $keycloakId = 'kc-timeline'): array
{
    return test()->getJson("/api/patient/{$keycloakId}/sales/{$sale->id}/timeline", $headers)->assertOk()->json('data');
}

it('gives one status item for two internal stage changes within the same patient status', function () {
    $sale = timelineSale($this->person, PipelineStage::SALES_ORDER_PREVENTIE_HERNIA);
    $this->travel(2)->days();
    moveSaleStage($sale, PipelineStage::SALES_DOCTOR_ASSESSMENT_HERNIA);

    expect(timelineOf($sale, $this->headers))->toBe([
        ['at' => '2026-11-02T10:00:00+01:00', 'label' => 'In behandeling bij Herniapoli', 'kind' => 'status', 'target' => null],
    ]);
});

it('adds a status item at the moment of the change when the patient status changes', function () {
    $sale = timelineSale($this->person, PipelineStage::SALES_ORDER_PREVENTIE_HERNIA);
    $this->travel(1)->days();
    moveSaleStage($sale, PipelineStage::SALES_DOCTOR_ASSESSMENT_HERNIA);
    $this->travelTo(Carbon::parse('2026-11-20 15:30:00'));
    moveSaleStage($sale, PipelineStage::SALES_ASSESSMENT_DONE_HERNIA);

    $changedAt = Activity::query()->where('sales_lead_id', $sale->id)->where('title', 'Status gewijzigd')->latest('id')->value('created_at');

    expect(timelineOf($sale, $this->headers))->toBe([
        ['at' => '2026-11-02T10:00:00+01:00', 'label' => 'In behandeling bij Herniapoli', 'kind' => 'status', 'target' => null],
        ['at' => Carbon::parse($changedAt)->toIso8601String(), 'label' => 'Besluit over behandeling', 'kind' => 'status', 'target' => null],
    ])->and(Carbon::parse($changedAt)->toIso8601String())->toBe('2026-11-20T15:30:00+01:00');
});

it('counts an automatic stage change derived from the orders as well', function () {
    $sale = timelineSale($this->person, PipelineStage::SALES_IN_BEHANDELING, Department::findPrivateScanId());
    $order = Order::factory()->create(['sales_lead_id' => $sale->id, 'pipeline_stage_id' => PipelineStage::ORDER_CONFIRM->id()]);
    $this->travel(3)->days();
    $order->update(['pipeline_stage_id' => PipelineStage::ORDER_GEWONNEN->id(), 'closed_at' => now()]);

    expect(Activity::query()->where('sales_lead_id', $sale->id)->where('additional->audit', Activity::AUDIT_SALES_AUTO_STAGE)->count())->toBe(1)
        ->and(collect(timelineOf($sale, $this->headers))->where('kind', 'status')->pluck('label', 'at')->all())->toBe([
            '2026-11-02T10:00:00+01:00' => 'In behandeling bij Privatescan',
            '2026-11-05T10:00:00+01:00' => 'Afgerond',
        ]);
});

it('gives one item with the current status at the start of a sale without status changes', function () {
    $sale = timelineSale($this->person, PipelineStage::SALES_AFTERCARE1_HERNIA);

    expect(timelineOf($sale, $this->headers))->toBe([
        ['at' => '2026-11-02T10:00:00+01:00', 'label' => 'Nazorg', 'kind' => 'status', 'target' => null],
    ]);
});

it('skips an unknown stage id in the history without failing', function () {
    $sale = timelineSale($this->person, PipelineStage::SALES_DOCTOR_ASSESSMENT_HERNIA);
    $this->travel(1)->days();
    app(ActivityRepository::class)->createSystem([
        'title'         => 'Status gewijzigd',
        'sales_lead_id' => $sale->id,
        'user_id'       => 1,
        'additional'    => ['attribute' => 'Status', 'old' => ['value' => 99999, 'label' => '-'], 'new' => ['value' => 88888, 'label' => '-']],
    ]);
    $this->travel(1)->days();
    app(ActivityRepository::class)->createSystem([
        'title'         => 'Status gewijzigd',
        'sales_lead_id' => $sale->id,
        'user_id'       => 1,
        'additional'    => ['attribute' => 'Status', 'old' => ['value' => 88888, 'label' => '-'], 'new' => ['value' => PipelineStage::SALES_ASSESSMENT_DONE_HERNIA->id(), 'label' => '-']],
    ]);

    expect(collect(timelineOf($sale, $this->headers))->pluck('label')->all())->toBe(['Besluit over behandeling']);
});

it('shows past and future appointments with the id of the appointments API and leaves orders without a date out', function () {
    $sale = timelineSale($this->person, PipelineStage::SALES_IN_BEHANDELING, Department::findPrivateScanId());
    $past = Order::factory()->create(['sales_lead_id' => $sale->id, 'pipeline_stage_id' => PipelineStage::ORDER_WACHTEN_UITVOERING->id(), 'first_examination_at' => '2026-10-20', 'first_examination_time' => '09:00']);
    $future = Order::factory()->create(['sales_lead_id' => $sale->id, 'pipeline_stage_id' => PipelineStage::ORDER_WACHTEN_UITVOERING->id(), 'first_examination_at' => '2027-01-12', 'first_examination_time' => '09:00']);
    Order::factory()->create(['sales_lead_id' => $sale->id, 'pipeline_stage_id' => PipelineStage::ORDER_WACHTEN_UITVOERING->id(), 'first_examination_at' => null]);

    $appointments = collect(timelineOf($sale, $this->headers))->where('kind', 'appointment')->values();
    $listed = collect($this->getJson("/api/patient/kc-timeline/appointments?sale_id={$sale->id}", $this->headers)->assertOk()->json('data'))->pluck('id');

    expect($appointments->pluck('at')->all())->toBe(['2026-10-20T09:00:00+02:00', '2027-01-12T09:00:00+01:00'])
        ->and($appointments->pluck('label')->unique()->all())->toBe(['Afspraak'])
        ->and($appointments->pluck('target.id')->all())->toBe(["order-{$past->id}", "order-{$future->id}"])
        ->and($listed->sort()->values()->all())->toBe($appointments->pluck('target.id')->sort()->values()->all());

    $this->getJson("/api/patient/kc-timeline/appointments/order-{$future->id}", $this->headers)->assertOk();
});

it('shows a published report on the sale and on an order of the sale as a result at the publication moment', function () {
    $sale = timelineSale($this->person, PipelineStage::SALES_IN_BEHANDELING, Department::findPrivateScanId());
    $order = Order::factory()->create(['sales_lead_id' => $sale->id]);
    $this->travelTo(Carbon::parse('2026-11-10 08:00:00'));
    $onSale = timelineReport($this->person, ['sales_lead_id' => $sale->id]);
    $this->travelTo(Carbon::parse('2026-11-12 14:00:00'));
    $onOrder = timelineReport($this->person, ['order_id' => $order->id]);

    $results = collect(timelineOf($sale, $this->headers))->where('kind', 'result')->values()->all();
    $documentIds = collect($this->getJson("/api/patient/kc-timeline/documents?sale_id={$sale->id}", $this->headers)->assertOk()->json('data'))->pluck('id');

    expect($results)->toBe([
        ['at' => '2026-11-10T08:00:00+01:00', 'label' => 'Uitslag beschikbaar', 'kind' => 'result', 'target' => ['id' => (string) $onSale->id, 'label' => 'MRI uitslag knie']],
        ['at' => '2026-11-12T14:00:00+01:00', 'label' => 'Uitslag beschikbaar', 'kind' => 'result', 'target' => ['id' => (string) $onOrder->id, 'label' => 'MRI uitslag knie']],
    ])->and($documentIds->sort()->values()->all())->toBe([$onSale->id, $onOrder->id]);
});

it('uses the publication moment, not the upload moment, of the report', function () {
    $sale = timelineSale($this->person, PipelineStage::SALES_IN_BEHANDELING, Department::findPrivateScanId());
    $file = timelineReport($this->person, ['sales_lead_id' => $sale->id], publish: false);
    $this->travelTo(Carbon::parse('2026-11-15 11:00:00'));
    $file->activity->portalPersons()->attach($this->person->id);

    expect(collect(timelineOf($sale, $this->headers))->firstWhere('kind', 'result')['at'])->toBe('2026-11-15T11:00:00+01:00');
});

it('gives no result for an unpublished report, another type, a type hidden from the patient or another sale', function () {
    $sale = timelineSale($this->person, PipelineStage::SALES_IN_BEHANDELING, Department::findPrivateScanId());
    $otherSale = timelineSale($this->person, PipelineStage::SALES_IN_BEHANDELING, Department::findPrivateScanId());
    timelineReport($this->person, ['sales_lead_id' => $sale->id], publish: false);
    timelineReport($this->person, ['sales_lead_id' => $sale->id], type: null);
    timelineReport($this->person, ['sales_lead_id' => $otherSale->id]);
    timelineReport($this->person, ['sales_lead_id' => $sale->id], publish: false)->activity->portalPersons()->attach(Person::factory()->create()->id);

    expect(collect(timelineOf($sale, $this->headers))->where('kind', 'result')->all())->toBeEmpty();

    timelineReport($this->person, ['sales_lead_id' => $sale->id]);
    DocumentType::query()->where('key', DocumentType::KEY_REPORT)->update(['show_in_patient_portal' => false]);

    expect(collect(timelineOf($sale, $this->headers))->where('kind', 'result')->all())->toBeEmpty();
});

it('removes the result when the report is unpublished', function () {
    $sale = timelineSale($this->person, PipelineStage::SALES_IN_BEHANDELING, Department::findPrivateScanId());
    $file = timelineReport($this->person, ['sales_lead_id' => $sale->id]);
    expect(collect(timelineOf($sale, $this->headers))->where('kind', 'result'))->toHaveCount(1);

    $file->activity->portalPersons()->detach($this->person->id);

    expect(collect(timelineOf($sale, $this->headers))->where('kind', 'result'))->toBeEmpty();
});

it('never shows internal stage names, user names, prices or comments', function () {
    $sale = timelineSale($this->person, PipelineStage::SALES_ORDER_PREVENTIE_HERNIA);
    $this->travel(1)->days();
    moveSaleStage($sale, PipelineStage::SALES_DOCTOR_ASSESSMENT_HERNIA);
    Order::factory()->create(['sales_lead_id' => $sale->id, 'pipeline_stage_id' => PipelineStage::ORDER_WACHTEN_UITVOERING->id(), 'first_examination_at' => '2027-01-12', 'total_price' => 1295.00]);
    timelineReport($this->person, ['sales_lead_id' => $sale->id, 'comment' => 'Fictieve interne notitie']);

    $this->getJson("/api/patient/kc-timeline/sales/{$sale->id}/timeline", $this->headers)
        ->assertOk()
        ->assertDontSee('Casus bij arts ter beoordeling')
        ->assertDontSee('Onderzoek via Privatescan')
        ->assertDontSee('Fictieve interne notitie')
        ->assertDontSee('1295')
        ->assertDontSee('Fictieve Patiënt')
        ->assertDontSee('Example')
        ->assertJsonStructure(['data' => [['at', 'label', 'kind', 'target']]]);
});

it('sorts by moment, and on the same moment status before appointment before result', function () {
    $sale = timelineSale($this->person, PipelineStage::SALES_IN_BEHANDELING, Department::findPrivateScanId());
    timelineReport($this->person, ['sales_lead_id' => $sale->id]);
    Order::factory()->create(['sales_lead_id' => $sale->id, 'pipeline_stage_id' => PipelineStage::ORDER_WACHTEN_UITVOERING->id(), 'first_examination_at' => '2026-11-02', 'first_examination_time' => '10:00']);
    Order::factory()->create(['sales_lead_id' => $sale->id, 'pipeline_stage_id' => PipelineStage::ORDER_WACHTEN_UITVOERING->id(), 'first_examination_at' => '2026-11-01', 'first_examination_time' => '08:00']);

    expect(collect(timelineOf($sale, $this->headers))->map(fn (array $item) => "{$item['at']} {$item['kind']}")->all())->toBe([
        '2026-11-01T08:00:00+01:00 appointment',
        '2026-11-02T10:00:00+01:00 status',
        '2026-11-02T10:00:00+01:00 appointment',
        '2026-11-02T10:00:00+01:00 result',
    ]);
});

it('outputs the moments in the app timezone', function () {
    $sale = timelineSale($this->person, PipelineStage::SALES_IN_BEHANDELING, Department::findPrivateScanId());
    expect(timelineOf($sale, $this->headers)[0]['at'])->toBe('2026-11-02T10:00:00+01:00');

    config(['app.timezone' => 'UTC']);
    expect(timelineOf($sale, $this->headers)[0]['at'])->toBe('2026-11-02T09:00:00+00:00');
});

it('404s on a sale of another patient, an unknown sale and an unknown patient', function () {
    $foreign = timelineSale(Person::factory()->create(), PipelineStage::SALES_IN_BEHANDELING);

    $this->getJson("/api/patient/kc-timeline/sales/{$foreign->id}/timeline", $this->headers)->assertNotFound()->assertJsonMissingPath('data');
    $this->getJson('/api/patient/kc-timeline/sales/999999/timeline', $this->headers)->assertNotFound();
    $this->getJson('/api/patient/kc-timeline/sales/abc/timeline', $this->headers)->assertNotFound();
    $this->getJson("/api/patient/kc-unknown/sales/{$foreign->id}/timeline", $this->headers)->assertNotFound();
});

it('refuses the bearer token of another patient', function (string $route, int $status) {
    $sale = timelineSale($this->person, PipelineStage::SALES_IN_BEHANDELING);
    Person::factory()->create(['keycloak_user_id' => 'kc-timeline-other']);

    $this->getJson(patientUrl($route, 'kc-timeline', "sales/{$sale->id}/timeline"), asKeycloakPatient('kc-timeline-other'))
        ->assertStatus($status)
        ->assertJsonMissingPath('data');
})->with([
    'patient/{id} of another patient'  => ['id', 403],
    'patient/me: not an own sale'      => ['me', 404],
]);

it('shows the own timeline with the bearer of the patient', function (string $route) {
    $sale = timelineSale($this->person, PipelineStage::SALES_IN_BEHANDELING);

    $this->getJson(patientUrl($route, 'kc-timeline', "sales/{$sale->id}/timeline"), asKeycloakPatient('kc-timeline'))
        ->assertOk()
        ->assertJsonPath('data.0.kind', 'status');
})->with('patient routes');

it('refuses a request without valid credentials', function () {
    $sale = timelineSale($this->person, PipelineStage::SALES_IN_BEHANDELING);

    $this->getJson("/api/patient/kc-timeline/sales/{$sale->id}/timeline", ['X-API-KEY' => 'wrong-key'])
        ->assertUnauthorized()
        ->assertJsonMissingPath('data');
});

it('keeps the number of queries constant for more status changes and documents', function () {
    $sale = timelineSale($this->person, PipelineStage::SALES_ORDER_PREVENTIE_HERNIA);
    moveSaleStage($sale, PipelineStage::SALES_DOCTOR_ASSESSMENT_HERNIA);
    timelineReport($this->person, ['sales_lead_id' => $sale->id]);

    $queries = function () use ($sale): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        timelineOf($sale, $this->headers);

        return count(DB::getQueryLog());
    };
    $before = $queries();

    foreach ([PipelineStage::SALES_ASSESSMENT_DONE_HERNIA, PipelineStage::SALES_TREATMENT_PLANNED_HERNIA, PipelineStage::SALES_AFTERCARE1_HERNIA] as $stage) {
        moveSaleStage($sale, $stage);
        timelineReport($this->person, ['sales_lead_id' => $sale->id]);
    }

    expect(collect(timelineOf($sale, $this->headers))->where('kind', 'result'))->toHaveCount(4)
        ->and($queries())->toBe($before);
});

it('adds per appointment no more queries than the appointments list does', function () {
    $sale = timelineSale($this->person, PipelineStage::SALES_IN_BEHANDELING, Department::findPrivateScanId());
    $count = function (string $url): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson($url, $this->headers)->assertOk();

        return count(DB::getQueryLog());
    };
    $addAppointment = fn () => Order::factory()->create(['sales_lead_id' => $sale->id, 'pipeline_stage_id' => PipelineStage::ORDER_WACHTEN_UITVOERING->id(), 'first_examination_at' => '2027-01-12']);

    $addAppointment();
    $timelineOne = $count("/api/patient/kc-timeline/sales/{$sale->id}/timeline");
    $listOne = $count("/api/patient/kc-timeline/appointments?sale_id={$sale->id}");
    $addAppointment();
    $addAppointment();

    expect($count("/api/patient/kc-timeline/sales/{$sale->id}/timeline") - $timelineOne)
        ->toBeLessThanOrEqual($count("/api/patient/kc-timeline/appointments?sale_id={$sale->id}") - $listOne);
});
