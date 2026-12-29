<?php

use App\Models\Department;
use App\Models\DocumentType;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\SalesLead;
use App\Services\FormService;
use App\Services\PatientPortal\PatientDocumentRequestService;
use Carbon\Carbon;
use Database\Seeders\TestSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Webkul\Activity\Models\Activity;
use Webkul\Contact\Models\Person;

/*
 * Ticket PatientPortaal 15: GET actions (document requests), dashboard open_actions and the request_id check on upload.
 */

beforeEach(function () {
    $this->seed(TestSeeder::class);
    Storage::fake();
    Carbon::setTestNow(Carbon::parse('2026-12-29 10:00:00', 'Europe/Amsterdam'));
    config(['api.keys' => ['test-api-key'], 'patient_portal.stubs_enabled' => false]);
    $this->headers = ['X-API-KEY' => 'test-api-key'];
    $this->mock(FormService::class, fn ($mock) => $mock->shouldReceive('getOpenForms')->andReturn(0));

    $this->personA = Person::factory()->create(['keycloak_user_id' => 'kc-actions-a']);
    $this->personB = Person::factory()->create(['keycloak_user_id' => 'kc-actions-b']);
    $this->sale = actionsSale([$this->personA, $this->personB], 'Total Bodyscan Royal+');
    $this->referral = DocumentType::factory()->create(['name' => 'Verwijsbrief huisarts']);
});

afterEach(function () {
    Carbon::setTestNow();
});

function actionsSale(array $persons, string $product): SalesLead
{
    $sale = SalesLead::factory()->create(['department_id' => Department::findPrivateScanId()]);
    $sale->persons()->attach(collect($persons)->pluck('id')->all());
    $order = Order::factory()->create(['sales_lead_id' => $sale->id]);
    OrderItem::factory()->create(['order_id' => $order->id, 'name' => $product]);

    return $sale;
}

function documentRequestFor(SalesLead $sale, Person $person, DocumentType $type, string $dueDate = '2027-01-15', array $attributes = []): Activity
{
    $task = app(PatientDocumentRequestService::class)->request($sale, $person, $type, $dueDate, null);

    if ($attributes !== []) {
        $task->update($attributes);
    }

    return $task;
}

function asKeycloakPatient(string $subject): array
{
    config(['api.keys' => []]);
    $socialiteUser = new SocialiteUser;
    $socialiteUser->setRaw(['sub' => $subject]);
    $socialiteUser->map(['id' => $subject]);
    $provider = Mockery::mock();
    $provider->shouldReceive('userFromToken')->andReturn($socialiteUser);
    Socialite::shouldReceive('driver')->with('keycloak')->andReturn($provider);

    return ['Authorization' => 'Bearer test-token'];
}

function uploadForRequest(object $test, string $keycloakId, ?int $requestId): TestResponse
{
    return $test->post("/api/patient/{$keycloakId}/documents", array_filter([
        'name'       => 'Verwijsbrief',
        'file'       => UploadedFile::fake()->create('brief.pdf', 10, 'application/pdf'),
        'request_id' => $requestId,
    ]), $test->headers + ['Accept' => 'application/json']);
}

it('lists a published document request for the patient with their own token, in the final format', function () {
    $task = documentRequestFor($this->sale, $this->personA, $this->referral);
    $saleLabel = $this->getJson("/api/patient/kc-actions-a/sales/{$this->sale->id}", $this->headers)->json('data.label');

    $this->getJson('/api/patient/kc-actions-a/actions', asKeycloakPatient('kc-actions-a'))
        ->assertOk()
        ->assertExactJson([
            'data' => [[
                'id'     => "document_request-{$task->id}",
                'type'   => 'document_request',
                'label'  => 'Lever Verwijsbrief huisarts aan',
                'sale'   => ['id' => (string) $this->sale->id, 'label' => $saleLabel],
                'due_at' => '2027-01-15T23:59:00+01:00',
                'target' => ['id' => (string) $task->id, 'label' => 'Verwijsbrief huisarts'],
            ]],
            'meta' => ['current_page' => 1, 'per_page' => 15, 'total' => 1],
        ]);

    expect($saleLabel)->toBe('Total Bodyscan Royal+');
});

it('stores the deadline as the end of the local day in UTC and returns it with the local offset, winter and summer', function () {
    $winter = documentRequestFor($this->sale, $this->personA, $this->referral, '2027-01-15');
    $summer = documentRequestFor($this->sale, $this->personA, $this->referral, '2027-07-15');

    expect($winter->getRawOriginal('schedule_to'))->toBe('2027-01-15 22:59:00')
        ->and(DB::table('activities')->where('id', $summer->id)->value('schedule_to'))->toBe('2027-07-15 21:59:00');

    $this->getJson('/api/patient/kc-actions-a/actions', $this->headers)
        ->assertJsonPath('data.0.due_at', '2027-01-15T23:59:00+01:00')
        ->assertJsonPath('data.1.due_at', '2027-07-15T23:59:00+02:00');
});

it('sorts on due_at ascending with requests without a deadline last, and paginates', function () {
    $late = documentRequestFor($this->sale, $this->personA, $this->referral, '2027-03-01');
    $noDeadline = documentRequestFor($this->sale, $this->personA, $this->referral);
    $noDeadline->update(['schedule_to' => null]);
    $early = documentRequestFor($this->sale, $this->personA, $this->referral, '2027-01-02');

    $this->getJson('/api/patient/kc-actions-a/actions', $this->headers)
        ->assertJsonPath('data.*.target.id', [(string) $early->id, (string) $late->id, (string) $noDeadline->id])
        ->assertJsonPath('data.2.due_at', null);

    $this->getJson('/api/patient/kc-actions-a/actions?per_page=1&page=2', $this->headers)
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.target.id', (string) $late->id)
        ->assertJsonPath('meta', ['current_page' => 2, 'per_page' => 1, 'total' => 3]);
});

it('drops a request once the patient uploads for it, also from the dashboard, while the task stays open for staff', function () {
    $task = documentRequestFor($this->sale, $this->personA, $this->referral);

    $this->getJson('/api/patient/kc-actions-a/dashboard', $this->headers)->assertJsonPath('data.open_actions.count', 1);

    uploadForRequest($this, 'kc-actions-a', $task->id)->assertCreated();

    $this->getJson('/api/patient/kc-actions-a/actions', $this->headers)->assertJsonCount(0, 'data')->assertJsonPath('meta.total', 0);
    $this->getJson('/api/patient/kc-actions-a/dashboard', $this->headers)->assertJsonPath('data.open_actions', ['count' => 0, 'items' => []]);

    expect($task->fresh()->is_done)->toBeFalse()
        ->and(Activity::query()->where('type', 'file')->where('person_id', $this->personA->id)->sole()->additional)
        ->toMatchArray(['processing_status' => 'received', 'request_id' => $task->id]);
});

it('drops a request that staff mark as done, and a GET changes nothing', function () {
    $task = documentRequestFor($this->sale, $this->personA, $this->referral);
    $before = [Activity::query()->count(), DB::table('activity_portal_persons')->count(), $task->fresh()->updated_at];

    $this->getJson('/api/patient/kc-actions-a/actions', $this->headers)->assertJsonCount(1, 'data');
    $this->getJson('/api/patient/kc-actions-a/actions', $this->headers)->assertJsonCount(1, 'data');

    expect([Activity::query()->count(), DB::table('activity_portal_persons')->count(), $task->fresh()->updated_at])->toEqual($before);

    $task->update(['is_done' => true]);

    $this->getJson('/api/patient/kc-actions-a/actions', $this->headers)->assertJsonCount(0, 'data');
});

it('refuses the token of another patient', function () {
    documentRequestFor($this->sale, $this->personA, $this->referral);

    $this->getJson('/api/patient/kc-actions-a/actions', asKeycloakPatient('kc-actions-b'))->assertForbidden();
});

it('never shows a request published to another person on the same sale', function () {
    documentRequestFor($this->sale, $this->personB, $this->referral);

    $this->getJson('/api/patient/kc-actions-a/actions', $this->headers)->assertJsonCount(0, 'data');
    $this->getJson('/api/patient/kc-actions-b/actions', $this->headers)->assertJsonCount(1, 'data');
});

it('ignores unpublished requests, tasks without a requested type and ordinary tasks', function () {
    $unpublished = documentRequestFor($this->sale, $this->personA, $this->referral);
    $unpublished->portalPersons()->detach();

    $withoutType = Activity::query()->create(['type' => 'task', 'title' => 'Bel patiënt', 'is_done' => false, 'sales_lead_id' => $this->sale->id, 'person_id' => $this->personA->id, 'additional' => ['other' => 1]]);
    $withoutType->portalPersons()->attach($this->personA->id);
    Activity::query()->create(['type' => 'task', 'title' => 'Intern', 'is_done' => false, 'sales_lead_id' => $this->sale->id]);

    $this->getJson('/api/patient/kc-actions-a/actions', $this->headers)->assertOk()->assertJsonCount(0, 'data');
});

it('filters on sale: empty for a sale of someone else, 422 for a non-numeric sale_id', function () {
    $own = documentRequestFor($this->sale, $this->personA, $this->referral);
    $otherSale = actionsSale([$this->personA], 'Hart Check');
    documentRequestFor($otherSale, $this->personA, $this->referral);
    $saleOfB = actionsSale([$this->personB], 'Total Bodyscan');
    documentRequestFor($saleOfB, $this->personB, $this->referral);

    $this->getJson("/api/patient/kc-actions-a/actions?sale_id={$this->sale->id}", $this->headers)
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.target.id', (string) $own->id);
    $this->getJson("/api/patient/kc-actions-a/actions?sale_id={$saleOfB->id}", $this->headers)->assertOk()->assertJsonCount(0, 'data');
    $this->getJson('/api/patient/kc-actions-a/actions?sale_id=abc', $this->headers)->assertUnprocessable()->assertJsonValidationErrors('sale_id');
});

it('shows only the document type name to the patient, never the free text of the task', function () {
    documentRequestFor($this->sale, $this->personA, $this->referral, attributes: ['comment' => 'Fictieve interne notitie', 'title' => 'Fictieve interne titel']);

    $json = $this->getJson('/api/patient/kc-actions-a/actions', $this->headers)->assertOk()->getContent();

    expect($json)->not->toContain('Fictieve interne notitie')->not->toContain('Fictieve interne titel');
});

it('rejects an upload whose request_id is not an open request of this patient and stores nothing', function (string $case) {
    $task = documentRequestFor($this->sale, $this->personB, $this->referral);
    $requestId = match ($case) {
        'of another person' => $task->id,
        'done'              => documentRequestFor($this->sale, $this->personA, $this->referral, attributes: ['is_done' => true])->id,
        'non-existent'      => 999999,
        'ordinary task'     => Activity::query()->create(['type' => 'task', 'title' => 'Intern', 'is_done' => false, 'sales_lead_id' => $this->sale->id])->id,
    };
    $before = Activity::query()->count();

    uploadForRequest($this, 'kc-actions-a', $requestId)->assertUnprocessable()->assertJsonValidationErrors('request_id');

    expect(Activity::query()->count())->toBe($before)
        ->and(Storage::allFiles())->toBe([]);
})->with(['of another person', 'done', 'non-existent', 'ordinary task']);

it('fills dashboard open_actions with the count and the first 3 items of GET actions', function () {
    foreach (['2027-01-05', '2027-01-03', '2027-02-01', '2027-01-04'] as $date) {
        documentRequestFor($this->sale, $this->personA, $this->referral, $date);
    }

    $actions = $this->getJson('/api/patient/kc-actions-a/actions', $this->headers)->json('data');

    $this->getJson('/api/patient/kc-actions-a/dashboard', $this->headers)
        ->assertOk()
        ->assertJsonPath('data.open_actions', ['count' => 4, 'items' => array_slice($actions, 0, 3)]);
});

it('runs the same number of queries for 1 and for 5 requests across 2 sales', function () {
    $secondSale = actionsSale([$this->personA], 'Hart Check');
    documentRequestFor($this->sale, $this->personA, $this->referral);

    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson('/api/patient/kc-actions-a/actions', $this->headers)->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    $one = $count();

    foreach (range(1, 2) as $i) {
        documentRequestFor($this->sale, $this->personA, DocumentType::factory()->create());
        documentRequestFor($secondSale, $this->personA, $this->referral);
    }
    uploadForRequest($this, 'kc-actions-a', documentRequestFor($secondSale, $this->personA, $this->referral)->id)->assertCreated();

    $this->getJson('/api/patient/kc-actions-a/actions', $this->headers)->assertJsonCount(5, 'data');

    expect($count())->toBe($one);
});
