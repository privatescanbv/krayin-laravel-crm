<?php

use App\Enums\PatientMessageSenderType;
use App\Enums\PipelineStage;
use App\Models\Department;
use App\Models\DocumentType;
use App\Models\Order;
use App\Models\PatientMessage;
use App\Models\SalesLead;
use App\Services\FormService;
use App\Services\PatientPortal\PatientDocumentRequestService;
use Carbon\Carbon;
use Database\Seeders\TestSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Webkul\Activity\Models\Activity;
use Webkul\Contact\Models\Person;

/*
 * Ticket PatientPortaal 16: GET dashboard of the new portal. Open actions and sales are covered in
 * PatientActionsTest and PatientSalesTest, the clinic role in PatientApiClinicRoleAccessTest.
 */

beforeEach(function () {
    $this->seed(TestSeeder::class);
    Carbon::setTestNow(Carbon::parse('2026-12-29 10:00:00', 'Europe/Amsterdam'));
    config(['api.keys' => ['test-api-key'], 'patient_portal.stubs_enabled' => false]);
    $this->headers = ['X-API-KEY' => 'test-api-key'];
    $this->mock(FormService::class, fn ($mock) => $mock->shouldReceive('getOpenForms')->andReturn(0));

    $this->person = Person::factory()->create(['keycloak_user_id' => 'kc-dashboard-a', 'name' => 'Testpatiënt Dashboard']);
    $this->other = Person::factory()->create(['keycloak_user_id' => 'kc-dashboard-b']);
});

afterEach(function () {
    Carbon::setTestNow();
});

function dashboardSale(Person $person, PipelineStage $stage = PipelineStage::SALES_IN_BEHANDELING): SalesLead
{
    $sale = SalesLead::factory()->create(['pipeline_stage_id' => $stage->id(), 'department_id' => Department::findPrivateScanId()]);
    $sale->persons()->attach($person->id);

    return $sale;
}

function dashboardAppointment(SalesLead $sale, string $date, string $time = '09:00'): Order
{
    return Order::factory()->create([
        'sales_lead_id'          => $sale->id,
        'pipeline_stage_id'      => PipelineStage::ORDER_WACHTEN_UITVOERING->id(),
        'first_examination_at'   => $date,
        'first_examination_time' => $time,
    ]);
}

function dashboardDocument(Person $person, bool $showInPortal = true): Activity
{
    $activity = Activity::query()->create(['title' => 'Uitslag', 'type' => 'file', 'is_done' => 1, 'document_type_id' => DocumentType::factory()->create(['show_in_patient_portal' => $showInPortal])->id]);
    $activity->portalPersons()->attach($person->id);
    $activity->files()->create(['name' => 'uitslag.pdf', 'path' => "activities/{$activity->id}/uitslag.pdf"]);

    return $activity;
}

it('counts only unread staff and system messages, the same as counters', function () {
    PatientMessage::withoutEvents(function () {
        foreach ([[PatientMessageSenderType::STAFF, false], [PatientMessageSenderType::SYSTEM, false], [PatientMessageSenderType::STAFF, true], [PatientMessageSenderType::PATIENT, false]] as [$sender, $read]) {
            PatientMessage::factory()->create(['person_id' => $this->person->id, 'sender_type' => $sender, 'is_read' => $read]);
        }
        PatientMessage::factory()->create(['person_id' => $this->other->id, 'sender_type' => PatientMessageSenderType::STAFF, 'is_read' => false]);
    });

    $this->getJson('/api/patient/kc-dashboard-a/dashboard', $this->headers)->assertOk()->assertJsonPath('data.unread_messages', 2);
    $this->getJson('/api/patient/kc-dashboard-a/counters', $this->headers)->assertOk()->assertJsonPath('new_messages_count', 2);
});

it('shows the open forms count from Forms', function () {
    $this->mock(FormService::class, fn ($mock) => $mock->shouldReceive('getOpenForms')->with($this->person->id)->andReturn(3));

    $this->getJson('/api/patient/kc-dashboard-a/dashboard', $this->headers)->assertOk()->assertJsonPath('data.open_forms', 3);
});

it('falls back to -1 open forms when Forms fails, fills the rest and logs one warning without personal data', function () {
    $this->mock(FormService::class, fn ($mock) => $mock->shouldReceive('getOpenForms')->andThrow(new Exception('Forms API kon niet worden bereikt')));
    dashboardDocument($this->person);
    dashboardAppointment(dashboardSale($this->person), '2027-01-12');
    PatientMessage::query()->delete();
    PatientMessage::withoutEvents(fn () => PatientMessage::factory()->create(['person_id' => $this->person->id, 'sender_type' => PatientMessageSenderType::STAFF, 'is_read' => false]));
    Log::spy();

    $this->getJson('/api/patient/kc-dashboard-a/dashboard', $this->headers)
        ->assertOk()
        ->assertJsonPath('data.open_forms', -1)
        ->assertJsonPath('data.unread_messages', 1)
        ->assertJsonPath('data.unread_documents', 1)
        ->assertJsonPath('data.next_appointment.start_at', '2027-01-12T09:00:00+01:00')
        ->assertJsonCount(1, 'data.sales');

    Log::shouldHaveReceived('warning')->once();
    Log::shouldHaveReceived('warning')->with(
        'PatientCounter: open forms count unavailable, falling back to -1',
        Mockery::on(function (array $context): bool {
            $logged = json_encode($context);

            return array_keys($context) === ['person_id', 'error']
                && $context['person_id'] === $this->person->id
                && ! str_contains($logged, 'Testpatiënt')
                && ! str_contains($logged, 'kc-dashboard-a')
                && collect($this->person->emails)->pluck('value')->filter()->every(fn (string $email) => ! str_contains($logged, $email));
        }),
    );
});

it('counts only published portal documents of this patient that are not read', function () {
    dashboardDocument($this->person);
    dashboardDocument($this->person)->portalPersons()->updateExistingPivot($this->person->id, ['seen_at' => now()]);
    dashboardDocument($this->person, showInPortal: false);
    dashboardDocument($this->other);

    $this->getJson('/api/patient/kc-dashboard-a/dashboard', $this->headers)->assertOk()->assertJsonPath('data.unread_documents', 1);
});

it('shows the next future appointment of the own sales with the local offset', function (string $date, string $expectedStart) {
    $sale = dashboardSale($this->person);
    dashboardAppointment($sale, '2026-12-01');
    $next = dashboardAppointment($sale, $date);
    dashboardAppointment($sale, '2027-09-01');
    dashboardAppointment(dashboardSale($this->other), '2027-01-02');

    $this->getJson('/api/patient/kc-dashboard-a/dashboard', $this->headers)
        ->assertOk()
        ->assertJsonPath('data.next_appointment.id', 'order-'.$next->id)
        ->assertJsonPath('data.next_appointment.start_at', $expectedStart);
})->with([
    'winter time' => ['2027-01-12', '2027-01-12T09:00:00+01:00'],
    'summer time' => ['2027-07-12', '2027-07-12T09:00:00+02:00'],
]);

it('has no next appointment when the patient only has past appointments', function () {
    dashboardAppointment(dashboardSale($this->person), '2026-12-01');
    dashboardAppointment(dashboardSale($this->other), '2027-01-12');

    $this->getJson('/api/patient/kc-dashboard-a/dashboard', $this->headers)->assertOk()->assertJsonPath('data.next_appointment', null);
});

it('shows the contact block from the configuration', function () {
    config(['patient_portal.contact' => ['phone' => '+31 20 000 0000', 'email' => 'info@example.com', 'opening_hours' => 'Ma-vr 8:30-17:00']]);

    $this->getJson('/api/patient/kc-dashboard-a/dashboard', $this->headers)
        ->assertOk()
        ->assertJsonPath('data.contact', ['phone' => '+31 20 000 0000', 'email' => 'info@example.com', 'opening_hours' => 'Ma-vr 8:30-17:00']);
});

it('reads the contact block from env, null when the variable is empty', function () {
    $variables = ['PATIENT_PORTAL_CONTACT_PHONE' => '+31 20 000 0000', 'PATIENT_PORTAL_CONTACT_EMAIL' => 'info@example.com', 'PATIENT_PORTAL_CONTACT_OPENING_HOURS' => ''];
    foreach ($variables as $name => $value) {
        $_ENV[$name] = $_SERVER[$name] = $value;
    }

    try {
        expect((require config_path('patient_portal.php'))['contact'])
            ->toBe(['phone' => '+31 20 000 0000', 'email' => 'info@example.com', 'opening_hours' => null]);
    } finally {
        foreach (array_keys($variables) as $name) {
            unset($_ENV[$name], $_SERVER[$name]);
        }
    }

    expect((require config_path('patient_portal.php'))['contact'])->toBe(['phone' => null, 'email' => null, 'opening_hours' => null]);
});

it('runs the same number of queries for 1 and for 4 active sales with an order and a document request each', function () {
    $type = DocumentType::factory()->create(['name' => 'Verwijsbrief huisarts']);
    $addSale = function () use ($type): void {
        $sale = dashboardSale($this->person);
        dashboardAppointment($sale, '2027-02-01');
        app(PatientDocumentRequestService::class)->request($sale, $this->person, $type, '2027-01-15', null);
    };
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson('/api/patient/kc-dashboard-a/dashboard', $this->headers)->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    $addSale();
    $one = $count();
    foreach (range(1, 3) as $i) {
        $addSale();
    }

    $this->getJson('/api/patient/kc-dashboard-a/dashboard', $this->headers)->assertJsonCount(4, 'data.sales')->assertJsonPath('data.open_actions.count', 4);
    expect($count())->toBe($one);
});

it('forbids a patient token on the dashboard of another patient and allows the own one', function () {
    $headers = asKeycloakPatient('kc-dashboard-b');

    $this->getJson('/api/patient/kc-dashboard-a/dashboard', $headers)->assertForbidden()->assertJsonMissingPath('data');
    $this->getJson('/api/patient/kc-dashboard-b/dashboard', $headers)->assertOk()->assertJsonPath('data.unread_messages', 0);
    $this->getJson('/api/patient/me/dashboard', $headers)->assertOk()->assertJsonPath('data.unread_messages', 0);
});

it('returns 404 for an unknown patient with an API key', function () {
    $this->getJson('/api/patient/kc-unknown/dashboard', $this->headers)->assertNotFound();
});
