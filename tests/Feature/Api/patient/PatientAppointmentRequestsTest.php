<?php

use App\Enums\ActivityType;
use App\Enums\Departments;
use App\Enums\PipelineStage;
use App\Models\ClinicDepartment;
use App\Models\Department;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Resource;
use App\Models\ResourceOrderItem;
use App\Models\SalesLead;
use Carbon\Carbon;
use Database\Seeders\TestSeeder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Webkul\Activity\Models\Activity;
use Webkul\Contact\Models\Person;
use Webkul\User\Models\Group;
use Webkul\User\Models\Role;

use function Pest\Laravel\get;

/*
 * Ticket PatientPortaal 19: a patient asks to change or cancel an appointment; an open task on the order.
 * Concurrency on MySQL: tests/Mysql/PatientAppointmentRequestConcurrencyTest.php.
 */

beforeEach(function () {
    $this->seed(TestSeeder::class);
    config(['api.keys' => ['test-api-key'], 'patient_portal.stubs_enabled' => false]);
    $this->headers = ['X-API-KEY' => 'test-api-key'];
    $this->travelTo(Carbon::parse('2027-01-12 09:15:00', 'Europe/Amsterdam'));
    $this->person = Person::factory()->create(['keycloak_user_id' => 'kc-appt-req']);
    [$this->order, $this->booking] = appointmentRequestFixture($this->person);
    $this->url = fn (string $appointmentId, string $patient = 'kc-appt-req') => "/api/patient/{$patient}/appointments/{$appointmentId}/requests";
    $this->valid = ['type' => 'change', 'reason' => 'Ik ben die week op vakantie.', 'preference' => 'Liefst in de ochtend, week 3.'];
});

/**
 * @return array{0: Order, 1: ResourceOrderItem}
 */
function appointmentRequestFixture(Person $person): array
{
    $sale = SalesLead::factory()->create();
    $sale->persons()->attach($person->id);

    $department = ClinicDepartment::factory()->create();
    $resource = Resource::factory()->create(['clinic_department_id' => $department->id]);

    $order = Order::factory()->create(['sales_lead_id' => $sale->id, 'pipeline_stage_id' => PipelineStage::ORDER_INGEPLAND->id()]);
    $item = OrderItem::factory()->create(['order_id' => $order->id, 'person_id' => $person->id]);
    $booking = ResourceOrderItem::factory()->create([
        'orderitem_id' => $item->id,
        'resource_id'  => $resource->id,
        'from'         => Carbon::parse('2027-01-20 10:30:00', 'Europe/Amsterdam'),
        'to'           => Carbon::parse('2027-01-20 11:00:00', 'Europe/Amsterdam'),
    ]);
    $order->refresh()->update(['pipeline_stage_id' => PipelineStage::ORDER_INGEPLAND->id()]);

    return [$order, $booking];
}

function appointmentRequestTasks(): Collection
{
    return Activity::query()->where('type', ActivityType::TASK->value)->get();
}

it('creates an open task on the order for a change request', function () {
    $listId = $this->getJson('/api/patient/kc-appt-req/appointments', $this->headers)->assertOk()->json('data.0.id');
    $systemLinesBefore = Activity::query()->where('type', ActivityType::SYSTEM->value)->count();

    $response = $this->postJson(($this->url)($listId), $this->valid, $this->headers)->assertCreated();

    $task = appointmentRequestTasks()->sole();
    $privatescanGroup = Group::where('department_id', Department::where('name', Departments::PRIVATESCAN->value)->value('id'))->value('id');

    $response->assertExactJson(['data' => [
        'id'             => (string) $task->id,
        'appointment_id' => (string) $this->booking->id,
        'type'           => 'change',
        'status'         => ['id' => 'open', 'label' => 'In behandeling'],
        'created_at'     => '2027-01-12T09:15:00+01:00',
    ]]);
    expect($listId)->toBe((string) $this->booking->id)
        ->and($task->title)->toBe('Verzoek afspraak wijzigen')
        ->and($task->is_done)->toBeFalse()
        ->and($task->order_id)->toBe($this->order->id)
        ->and($task->person_id)->toBe($this->person->id)
        ->and($task->group_id)->toBe($privatescanGroup)
        ->and($task->user_id)->toBeNull()
        ->and($task->created_by)->toBeNull()
        ->and($task->comment)->toBe("Afspraak: 20-01-2027 10:30\nReden: Ik ben die week op vakantie.\nVoorkeur: Liefst in de ochtend, week 3.")
        ->and($task->additional)->toBe(['source' => 'patient_portal', 'appointment_id' => (string) $this->booking->id, 'request_type' => 'change']);

    // Audit level 1: the task is the record; no extra logbook line.
    expect(Activity::query()->where('type', ActivityType::SYSTEM->value)->count())->toBe($systemLinesBefore);
});

it('titles a cancel request and works without a preference', function () {
    $this->postJson(($this->url)("order-{$this->order->id}"), ['type' => 'cancel', 'reason' => 'Ik ben verhuisd.'], $this->headers)
        ->assertCreated()
        ->assertJsonPath('data.type', 'cancel')
        ->assertJsonPath('data.appointment_id', (string) $this->booking->id);

    $task = appointmentRequestTasks()->sole();
    expect($task->title)->toBe('Verzoek afspraak annuleren')
        ->and($task->comment)->toEndWith("Reden: Ik ben verhuisd.\nVoorkeur: geen");
});

it('shows the task on the order and in the queue of open tasks', function () {
    $id = $this->postJson(($this->url)((string) $this->booking->id), $this->valid, $this->headers)->assertCreated()->json('data.id');

    $this->actingAs(getDefaultAdmin(), 'user');

    // The order page (/admin/orders/view/{id}) loads its activity list from this endpoint.
    expect(collect($this->getJson(route('admin.orders.activities.index', $this->order->id))->assertOk()->json('data'))->pluck('id'))
        ->toContain((int) $id);

    $queueIds = getDatagridIds(get('/admin/operational-dashboard/queues?queue=our-tasks&department='.urlencode(Departments::PRIVATESCAN->value)));
    expect($queueIds)->toContain((int) $id);
});

it('returns the open request for a second request, whatever type, text or id form', function () {
    $first = $this->postJson(($this->url)((string) $this->booking->id), $this->valid, $this->headers)->assertCreated()->json('data');

    $this->travel(2)->hours();

    $this->postJson(($this->url)("order-{$this->order->id}"), ['type' => 'cancel', 'reason' => 'Andere reden'], $this->headers)
        ->assertOk()
        ->assertExactJson(['data' => $first]);

    expect(appointmentRequestTasks())->toHaveCount(1)
        ->and(appointmentRequestTasks()->sole()->comment)->not->toContain('Andere reden');
});

it('accepts a new request once the task is done', function () {
    $first = $this->postJson(($this->url)((string) $this->booking->id), $this->valid, $this->headers)->assertCreated()->json('data.id');

    Activity::findOrFail($first)->update(['is_done' => true]);

    $second = $this->postJson(($this->url)((string) $this->booking->id), ['type' => 'cancel', 'reason' => 'Toch niet'], $this->headers)
        ->assertCreated()
        ->json('data.id');

    expect($second)->not->toBe($first)
        ->and(appointmentRequestTasks())->toHaveCount(2);
});

it('keeps requests of two appointments on one order apart', function () {
    $partner = Person::factory()->create(['keycloak_user_id' => 'kc-appt-partner']);
    $this->order->salesLead->persons()->attach($partner->id);
    $item = OrderItem::factory()->create(['order_id' => $this->order->id, 'person_id' => $partner->id]);
    $partnerBooking = ResourceOrderItem::factory()->create([
        'orderitem_id' => $item->id,
        'resource_id'  => $this->booking->resource_id,
        'from'         => now()->addWeek(),
        'to'           => now()->addWeek()->addHour(),
    ]);

    $this->postJson(($this->url)((string) $this->booking->id), $this->valid, $this->headers)->assertCreated();
    $this->postJson(($this->url)((string) $partnerBooking->id, 'kc-appt-partner'), $this->valid, $this->headers)->assertCreated();

    expect(appointmentRequestTasks()->pluck('person_id')->sort()->values()->all())
        ->toBe(collect([$this->person->id, $partner->id])->sort()->values()->all());
});

it('answers 404 for an appointment of another patient or an unknown patient, without a task', function () {
    $other = Person::factory()->create(['keycloak_user_id' => 'kc-appt-other']);
    [$otherOrder, $otherBooking] = appointmentRequestFixture($other);

    $this->postJson(($this->url)((string) $otherBooking->id), $this->valid, $this->headers)->assertNotFound();
    $this->postJson(($this->url)("order-{$otherOrder->id}"), $this->valid, $this->headers)->assertNotFound();
    $this->postJson(($this->url)('onzin'), $this->valid, $this->headers)->assertNotFound();
    $this->postJson(($this->url)((string) $this->booking->id, 'kc-unknown'), $this->valid, $this->headers)->assertNotFound();

    expect(appointmentRequestTasks())->toHaveCount(0);
});

it('rejects invalid input on the right field without a task and without repeating the text', function (array $body, string $field) {
    $response = $this->postJson(($this->url)((string) $this->booking->id), $body, $this->headers)
        ->assertUnprocessable()
        ->assertOnlyJsonValidationErrors([$field]);

    foreach (array_filter($body, fn ($value) => is_string($value) && strlen($value) > 6) as $value) {
        expect($response->getContent())->not->toContain($value);
    }
    expect(appointmentRequestTasks())->toHaveCount(0);
})->with([
    'no type'             => [['reason' => 'Vakantieperiode'], 'type'],
    'unknown type'        => [['type' => 'move', 'reason' => 'Vakantieperiode'], 'type'],
    'empty reason'        => [['type' => 'change', 'reason' => ''], 'reason'],
    'reason too long'     => [['type' => 'change', 'reason' => str_repeat('r', 2001)], 'reason'],
    'preference too long' => [['type' => 'change', 'reason' => 'Vakantieperiode', 'preference' => str_repeat('p', 2001)], 'preference'],
]);

it('accepts exactly 2000 characters in reason and preference', function () {
    $this->postJson(($this->url)((string) $this->booking->id), ['type' => 'change', 'reason' => str_repeat('r', 2000), 'preference' => str_repeat('p', 2000)], $this->headers)
        ->assertCreated();

    expect(appointmentRequestTasks()->sole()->comment)->toContain(str_repeat('r', 2000))->toContain(str_repeat('p', 2000));
});

it('keeps reason and preference out of the api log and the application log', function () {
    config(['api-http-log.enabled' => true]);
    $logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged) {
        $logged[] = json_encode([$event->message, $event->context], JSON_UNESCAPED_UNICODE);
    });

    $this->postJson(($this->url)((string) $this->booking->id), ['type' => 'change', 'reason' => 'Testreden-XYZ', 'preference' => 'Voorkeur-XYZ'], $this->headers)
        ->assertCreated();

    $apiHttp = collect($logged)->filter(fn (string $line) => str_contains($line, '"api_http"'));
    expect($apiHttp)->toHaveCount(1)
        ->and($apiHttp->first())->toContain('\"reason\":\"[REDACTED]\"')->toContain('\"preference\":\"[REDACTED]\"')
        ->and(implode("\n", $logged))->not->toContain('Testreden-XYZ')->not->toContain('Voorkeur-XYZ');
});

it('stores markup in the reason as literal text for the activity list', function () {
    $reason = '<script>alert(1)</script> <a href="https://example.com">x</a>';

    $this->postJson(($this->url)((string) $this->booking->id), ['type' => 'change', 'reason' => $reason], $this->headers)->assertCreated();

    $this->actingAs(getDefaultAdmin(), 'user');
    $item = collect($this->getJson(route('admin.orders.activities.index', $this->order->id))->json('data'))->firstWhere('type', 'task');

    // The list shows comments with additional.source = patient_portal as text (activityCommentText), never as HTML.
    expect($item['comment'])->toContain('Reden: '.$reason)
        ->and($item['additional']['source'])->toBe('patient_portal');
});

it('shows a reason with Vue template syntax literally on the task screen', function () {
    $reason = '{{ 7*7 }}';
    $preference = "{{ _openBlock.constructor('alert(1)')() }}";

    $this->postJson(($this->url)((string) $this->booking->id), ['type' => 'change', 'reason' => $reason, 'preference' => $preference], $this->headers)
        ->assertCreated();
    $task = appointmentRequestTasks()->sole();
    $this->withoutVite();

    // Opened from the activity list of the order (view redirects to the task screen) by an employee
    // without global admin rights: the description is a read-only textarea.
    $role = Role::create(['name' => 'Fictieve medewerker', 'permission_type' => 'custom', 'permissions' => ['activities', 'activities.view', 'activities.edit']]);
    $this->actingAs(makeUser(['role_id' => $role->id, 'view_permission' => 'global']), 'user');
    $page = $this->followingRedirects()->get(route('admin.activities.view', $task->id))->assertOk()->getContent();

    expect(expectTextNotCompiledByVue($page, $reason))->toBe(1)
        ->and(expectTextNotCompiledByVue($page, '_openBlock.constructor'))->toBe(1);
});

it('leaves no task and answers with an error when creating the task fails', function () {
    $logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged) {
        $logged[] = json_encode([$event->message, $event->context], JSON_UNESCAPED_UNICODE);
    });
    Activity::created(function (Activity $activity) {
        throw new RuntimeException('insert failed: '.$activity->comment);
    });

    $this->postJson(($this->url)((string) $this->booking->id), ['type' => 'change', 'reason' => 'Testreden-XYZ'], $this->headers)
        ->assertStatus(500)
        ->assertJsonPath('message', 'Je verzoek kon niet worden opgeslagen. Probeer het later opnieuw.');

    expect(appointmentRequestTasks())->toHaveCount(0)
        ->and(implode("\n", $logged))->toContain('Patient appointment request could not be saved')->not->toContain('Testreden-XYZ');
});
