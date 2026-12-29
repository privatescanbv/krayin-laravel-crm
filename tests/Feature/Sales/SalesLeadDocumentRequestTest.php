<?php

use App\Models\Department;
use App\Models\DocumentType;
use App\Models\SalesLead;
use App\Services\PatientPortal\PatientDocumentRequestService;
use Carbon\Carbon;
use Database\Seeders\TestSeeder;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Webkul\Activity\Models\Activity;
use Webkul\Contact\Models\Person;
use Webkul\Installer\Http\Middleware\CanInstall;
use Webkul\User\Models\Role;
use Webkul\User\Models\User;

/*
 * Ticket PatientPortaal 15: "Document opvragen" on the sale page creates a task published to one person of the sale.
 */

beforeEach(function () {
    test()->withoutMiddleware(CanInstall::class);
    $this->seed(TestSeeder::class);
    Carbon::setTestNow(Carbon::parse('2026-12-29 10:00:00', 'Europe/Amsterdam'));

    $this->person = Person::factory()->create();
    $this->sale = SalesLead::factory()->create(['department_id' => Department::findPrivateScanId()]);
    $this->sale->persons()->attach($this->person->id);
    $this->type = DocumentType::factory()->create(['name' => 'Verwijsbrief huisarts']);
    $this->url = route('admin.sales-leads.document-requests.store', $this->sale->id);
    $this->actingAs(getDefaultAdmin(), 'user');
});

afterEach(function () {
    Carbon::setTestNow();
});

function documentRequestEmployee(array $permissions): User
{
    $role = Role::create(['name' => 'Fictieve medewerker '.implode(',', $permissions), 'permission_type' => 'custom', 'permissions' => $permissions]);

    return makeUser(['role_id' => $role->id, 'view_permission' => 'global']);
}

it('creates a task with the requested type and deadline, published to the chosen person', function () {
    $employee = documentRequestEmployee(['sales-leads', 'sales-leads.view', 'activities', 'activities.create']);

    $this->actingAs($employee, 'user')
        ->postJson($this->url, ['person_id' => $this->person->id, 'document_type_id' => $this->type->id, 'due_date' => '2027-01-15'])
        ->assertCreated()
        ->assertJsonPath('message', 'Document opgevraagd.');

    $task = Activity::query()->where('type', 'task')->sole();

    expect($task->sales_lead_id)->toBe($this->sale->id)
        ->and($task->person_id)->toBe($this->person->id)
        ->and($task->user_id)->toBe($employee->id)
        ->and($task->created_by)->toBe($employee->id)
        ->and($task->is_done)->toBeFalse()
        ->and($task->additional)->toBe(['requested_document_type' => $this->type->id])
        ->and($task->getRawOriginal('schedule_to'))->toBe('2027-01-15 22:59:00')
        ->and($task->portalPersons->pluck('id')->all())->toBe([$this->person->id]);

    $this->getJson(route('admin.sales-leads.activities.index', $this->sale->id))
        ->assertOk()
        ->assertJsonFragment(['id' => $task->id, 'is_published_to_portal' => true]);
});

it('shows the button on the sale page only with the right to create activities', function () {
    $this->withoutVite();

    $this->get(route('admin.sales-leads.view', $this->sale->id))->assertOk()->assertSee('Document opvragen');

    $this->actingAs(documentRequestEmployee(['sales-leads', 'sales-leads.view', 'activities']), 'user')
        ->get(route('admin.sales-leads.view', $this->sale->id))->assertOk()->assertDontSee('Document opvragen');
});

it('shows person and document type names with Vue template syntax literally in the request form', function () {
    $this->withoutVite();
    $this->person->update(['first_name' => '{{ 7*7 }}', 'last_name' => 'Fictief']);
    $this->type->update(['name' => 'Type {{ 7*7 }}']);

    $page = $this->get(route('admin.sales-leads.view', $this->sale->id))->assertOk()->getContent();
    preg_match('#<script type="text/x-template" id="v-document-request-template">.*?</script>#s', $page, $template);

    // One person option and one document type option in the v-document-request x-template.
    expect($template)->not->toBeEmpty()
        ->and(expectTextNotCompiledByVue($template[0], '{{ 7*7 }}'))->toBe(2);
});

it('refuses a user without the right to create activities', function () {
    $this->actingAs(documentRequestEmployee(['sales-leads', 'sales-leads.view', 'activities']), 'user')
        ->postJson($this->url, ['person_id' => $this->person->id, 'document_type_id' => $this->type->id, 'due_date' => '2027-01-15'])
        ->assertForbidden();

    expect(Activity::query()->where('type', 'task')->exists())->toBeFalse();
});

it('gives a field error for a person outside the sale, an invalid type, or a date before today', function (string $field, Closure $input) {
    $valid = ['person_id' => $this->person->id, 'document_type_id' => $this->type->id, 'due_date' => '2027-01-15'];

    $this->postJson($this->url, array_merge($valid, $input->call($this)))
        ->assertUnprocessable()
        ->assertOnlyJsonValidationErrors($field);

    expect(Activity::query()->where('type', 'task')->exists())->toBeFalse();
})->with([
    'person of another sale' => ['person_id', fn () => ['person_id' => Person::factory()->create()->id]],
    'type to migrate'        => ['document_type_id', fn () => ['document_type_id' => DocumentType::findByKey(DocumentType::KEY_TO_MIGRATE)->id]],
    'non-existent type'      => ['document_type_id', fn () => ['document_type_id' => 999999]],
    'date before today'      => ['due_date', fn () => ['due_date' => '2026-12-28']],
    'not a date'             => ['due_date', fn () => ['due_date' => '15-01-2027']],
]);

it('accepts today as the deadline, as a local date', function () {
    Carbon::setTestNow(Carbon::parse('2027-01-15 00:30:00', 'Europe/Amsterdam'));

    $this->postJson($this->url, ['person_id' => $this->person->id, 'document_type_id' => $this->type->id, 'due_date' => '2027-01-15'])
        ->assertCreated();
});

it('leaves no task and no publication behind when publishing fails', function () {
    app()->bind(PatientDocumentRequestService::class, fn () => new class extends PatientDocumentRequestService
    {
        protected function publish(Activity $task, Person $person): void
        {
            throw new RuntimeException('Fictieve fout bij publiceren');
        }
    });
    $this->withoutExceptionHandling();

    expect(fn () => $this->postJson($this->url, ['person_id' => $this->person->id, 'document_type_id' => $this->type->id, 'due_date' => '2027-01-15']))
        ->toThrow(RuntimeException::class);

    expect(Activity::query()->where('type', 'task')->exists())->toBeFalse()
        ->and(DB::table('activity_portal_persons')->count())->toBe(0);
});

it('stores and logs no free text, and keeps no old input in the session', function () {
    $logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged) {
        $logged[] = $event->message.json_encode($event->context);
    });

    $this->postJson($this->url, ['person_id' => $this->person->id, 'document_type_id' => $this->type->id, 'due_date' => '2026-01-01', 'comment' => 'Fictieve vrije tekst'])
        ->assertUnprocessable();
    $this->postJson($this->url, ['person_id' => $this->person->id, 'document_type_id' => $this->type->id, 'due_date' => '2027-01-15', 'comment' => 'Fictieve vrije tekst'])
        ->assertCreated();

    expect(Activity::query()->where('type', 'task')->sole()->comment)->toBeNull()
        ->and(implode("\n", $logged))->not->toContain('Fictieve vrije tekst')->not->toContain('Activity store data')
        ->and(session()->getOldInput())->toBe([]);
});
