<?php

use App\Enums\PipelineStage;
use App\Mail\PatientMandateInvitationMail;
use App\Models\Department;
use App\Models\DocumentType;
use App\Models\PatientMandate;
use App\Models\SalesLead;
use App\Services\FormService;
use App\Services\ImpersonationService;
use App\Services\Insurance\InsuranceAuditLogger;
use App\Services\PatientPortal\PatientAccessHistoryService;
use App\Services\PatientPortal\PatientDocumentRequestService;
use Carbon\CarbonImmutable;
use Database\Seeders\TestSeeder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Webkul\Activity\Models\Activity;
use Webkul\Activity\Models\File as ActivityFile;
use Webkul\Contact\Models\Person;
use Webkul\Installer\Http\Middleware\CanInstall;
use Webkul\User\Models\Role;
use Webkul\User\Models\User;

/*
 * Ticket PatientPortaal 25: current access (GET patient/me/access) and access history (GET patient/me/access-history),
 * and the restricted audit of views by delegates. Full middleware stack, Socialite mocked; fictitious data.
 * P is the patient, D the delegate, X an unrelated patient.
 */

beforeEach(function () {
    $this->seed(TestSeeder::class);
    config([
        'api.keys'                    => ['test-api-key'], 'patient_portal.stubs_enabled' => false,
        'services.keycloak.client_id' => 'crm-app', 'services.keycloak.admin_password' => 'fictief-admin', 'services.keycloak.realm' => 'patients', 'services.keycloak.base_url_internal' => 'http://keycloak.test',
    ]);
    // Keycloak knows every invited address (ticket 23: the invitation asks Keycloak for the account).
    Http::preventStrayRequests();
    Http::fake(fn (HttpRequest $request) => match (true) {
        str_ends_with($request->url(), '/token')                                  => Http::response(['access_token' => 'fictief-admin-token']),
        str_ends_with($request->url(), '/password-reset-link')                    => Http::response(['reset_url' => 'https://portaal.example.test/activeren']),
        $request->method() === 'POST' && str_ends_with($request->url(), '/users') => Http::response(null, 201, ['Location' => '/users/kc-nieuw']),
        $request->method() === 'GET' && str_contains($request->url(), '/users?')  => Http::response(
            in_array($key = strtok((string) ($request['email'] ?? $request['username']), '@'), ['p', 'd', 'x'], true) ? [['id' => "kc-{$key}"]] : [],
        ),
        default => Http::response(['id' => 'rol-patient', 'name' => 'patient']),
    });
    Mail::fake();
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2026-12-29 10:00:00', 'Europe/Amsterdam'));
    $this->mock(FormService::class, fn ($mock) => $mock->shouldReceive('getOpenForms')->andReturn(0));

    $person = fn (string $key, string $name) => Person::factory()->create([
        'name'             => $name,
        'keycloak_user_id' => "kc-{$key}",
        'date_of_birth'    => '1980-01-01',
        'emails'           => [['value' => "{$key}@example.com", 'label' => 'eigen', 'is_default' => true]],
    ]);
    $this->patient = $person('p', 'Fictieve Patiënt');
    $this->delegate = $person('d', 'Account Gemachtigde');
    $this->other = $person('x', 'Andere Patiënt');

    $provider = Mockery::mock();
    $provider->shouldReceive('userFromToken')->andReturnUsing(function (string $token) {
        $user = new SocialiteUser;
        $user->setRaw(['sub' => "kc-{$token}"]);

        return $user->map(['id' => "kc-{$token}", 'email' => strtoupper($token).'@example.com']);
    });
    Socialite::shouldReceive('driver')->with('keycloak')->andReturn($provider);

    $this->sale = accessSale($this->patient, Department::findPrivateScanId());
    $this->herniaSale = accessSale($this->patient, Department::findHerniaId());
    $this->otherSale = accessSale($this->other, Department::findPrivateScanId());
});

function accessSale(Person $person, int $departmentId): SalesLead
{
    $sale = SalesLead::factory()->create(['pipeline_stage_id' => PipelineStage::SALES_IN_BEHANDELING->id(), 'department_id' => $departmentId]);
    $sale->persons()->attach($person->id);

    return $sale;
}

function accessCall(string $as, string $path, array $query = []): TestResponse
{
    return test()->json('GET', "/api/patient/me/{$path}".($query === [] ? '' : '?'.http_build_query($query)), [], ['Authorization' => "Bearer {$as}"]);
}

/**
 * Invites D for the sale with the real API and lets D accept: the mandate records come from the real code.
 */
function accessMandate(array $permissions = ['dossier', 'documents'], ?SalesLead $sale = null): PatientMandate
{
    test()->json('POST', '/api/patient/me/mandates/invitations', [
        'sale_id'     => ($sale ?? test()->sale)->id,
        'name'        => 'Fictieve Gemachtigde',
        'email'       => 'd@example.com',
        'purpose'     => 'Geheim doel van de machtiging',
        'permissions' => $permissions,
    ], ['Authorization' => 'Bearer p'])->assertCreated();

    preg_match('/token=([A-Za-z0-9]+)/', Mail::sent(PatientMandateInvitationMail::class)->last()->renderedHtml, $match);
    test()->json('POST', '/api/patient/me/mandate-invitations/accept', ['token' => $match[1]], ['Authorization' => 'Bearer d'])->assertOk();

    return PatientMandate::query()->latest('id')->firstOrFail();
}

function accessDocument(SalesLead $sale, bool $stored = true): ActivityFile
{
    $activity = Activity::query()->create([
        'title'            => 'Uitslag', 'type' => 'file', 'is_done' => 1, 'person_id' => test()->patient->id, 'sales_lead_id' => $sale->id,
        'document_type_id' => DocumentType::factory()->create(['show_in_patient_portal' => true])->id,
    ]);
    $activity->portalPersons()->attach(test()->patient->id);
    $file = ActivityFile::query()->create(['name' => 'geheime-uitslag.pdf', 'path' => "activities/{$activity->id}/geheime-uitslag.pdf", 'activity_id' => $activity->id]);

    if ($stored) {
        Storage::disk('local')->put($file->path, 'fictief');
    }

    return $file;
}

/**
 * @return list<array{0: string, 1: string, 2: string}> [action, outcome, actor category], newest first
 */
function accessEvents(array $query = []): array
{
    return collect(accessCall('p', 'access-history', $query + ['per_page' => 100])->assertOk()->json('data'))
        ->map(fn (array $event) => [$event['action'], $event['outcome'], $event['actor']['category']])
        ->all();
}

function delegateAudits(): Builder
{
    return Activity::query()->where('type', 'system')->where('additional->audit', Activity::AUDIT_MANDATE_ACCESS);
}

function impersonate(Person $person, string $action): Activity
{
    test()->actingAs(getDefaultAdmin(), 'user');
    $request = Request::create('/admin/impersonate', 'POST', server: ['REMOTE_ADDR' => '203.0.113.9', 'HTTP_USER_AGENT' => 'GeheimeBrowser/1.0']);
    $request->setLaravelSession(app('session.store'));
    app(ImpersonationService::class)->logActivity($person, $action, $request);

    return Activity::query()->latest('id')->firstOrFail();
}

// ── Current access ─────────────────────────────────────────────────────────────

it('gives per sale the patient, active delegates, open invitations apart and staff by department, without history', function () {
    $mandate = accessMandate();
    test()->json('POST', '/api/patient/me/mandates/invitations', [
        'sale_id' => $this->herniaSale->id, 'name' => 'Nog Niet Geaccepteerd', 'email' => 'n@example.com', 'purpose' => 'Doel', 'permissions' => ['messages'],
    ], ['Authorization' => 'Bearer p'])->assertCreated();

    $response = accessCall('p', 'access')->assertOk();
    $bySale = collect($response->json('data'))->keyBy('sale.id');

    expect($bySale)->toHaveCount(2)
        ->and($bySale[(string) $this->sale->id]['patient'])->toBe(['person_id' => $this->patient->id, 'name' => (string) $this->patient->name, 'permissions' => ['dossier', 'documents', 'messages', 'financial'], 'can_act' => true])
        ->and($bySale[(string) $this->sale->id]['delegates'])->toBe([[
            'mandate_id' => $mandate->id, 'name' => 'Fictieve Gemachtigde', 'permissions' => ['dossier', 'documents'], 'can_act' => false,
            'since'      => '2026-12-29T10:00:00+01:00', 'valid_until' => $mandate->valid_until?->setTimezone('Europe/Amsterdam')->toIso8601String(),
        ]])
        ->and($bySale[(string) $this->sale->id]['pending_invitations'])->toBe([])
        ->and($bySale[(string) $this->sale->id]['staff'])->toBe(['label' => 'Medewerker Privatescan'])
        ->and($bySale[(string) $this->herniaSale->id]['delegates'])->toBe([])
        ->and(array_column($bySale[(string) $this->herniaSale->id]['pending_invitations'], 'name'))->toBe(['Nog Niet Geaccepteerd'])
        ->and($bySale[(string) $this->herniaSale->id]['staff'])->toBe(['label' => 'Medewerker Herniapoli'])
        ->and(array_keys($bySale[(string) $this->sale->id]))->toBe(['sale', 'patient', 'delegates', 'pending_invitations', 'staff'])
        ->and($response->json('meta.not_recorded'))->toBe(PatientAccessHistoryService::NOT_RECORDED)
        ->and($response->getContent())->not->toContain('Geheim doel');

    expect(collect(accessCall('p', 'access', ['sale_id' => $this->sale->id])->json('data'))->pluck('sale.id')->all())->toBe([(string) $this->sale->id]);
    accessCall('p', 'access', ['sale_id' => $this->otherSale->id])->assertUnprocessable()->assertJsonValidationErrors(['sale_id']);
});

it('keeps the history after a revoke and drops the delegate from the current access at once', function () {
    $mandate = accessMandate();
    accessCall('d', "mandates/{$mandate->id}/sales/{$this->sale->id}")->assertOk();
    test()->json('POST', "/api/patient/me/mandates/{$mandate->id}/revoke", [], ['Authorization' => 'Bearer p'])->assertOk();

    expect(collect(accessCall('p', 'access')->json('data'))->firstWhere('sale.id', (string) $this->sale->id)['delegates'])->toBe([])
        ->and(accessEvents())->toBe([
            ['mandate_revoked', 'success', 'patient'],
            ['viewed', 'success', 'delegate'],
            ['mandate_granted', 'success', 'delegate'],
            ['invitation', 'sent', 'patient'],
        ]);
});

// ── History: fields ────────────────────────────────────────────────────────────

it('describes each event with source, time, holder, actor, action, outcome, object, sale, rights and validity', function () {
    $mandate = accessMandate();
    $file = accessDocument($this->sale);
    $this->travelTo(CarbonImmutable::parse('2026-12-29 14:05:00', 'Europe/Amsterdam'));
    accessCall('d', "mandates/{$mandate->id}/documents/{$file->id}/download")->assertOk();

    $event = accessCall('p', 'access-history')->assertOk()->json('data.0');
    $audit = delegateAudits()->latest('id')->firstOrFail();

    expect($event)->toBe([
        'id'             => $audit->id,
        'source'         => ['type' => 'access_log', 'id' => $audit->id],
        'occurred_at'    => '2026-12-29T14:05:00+01:00',
        'dossier_holder' => ['person_id' => $this->patient->id, 'name' => (string) $this->patient->name],
        'actor'          => ['category' => 'delegate', 'label' => 'Fictieve Gemachtigde'],
        'action'         => 'downloaded',
        'outcome'        => 'success',
        'object'         => ['category' => 'document', 'id' => $file->id],
        'sale'           => ['id' => (string) $this->sale->id, 'label' => 'Privatescan'],
        'mandate_id'     => $mandate->id,
        'share_id'       => null,
        'permissions'    => ['dossier', 'documents'],
        'can_act'        => false,
        'valid_until'    => $mandate->valid_until?->setTimezone('Europe/Amsterdam')->toIso8601String(),
    ]);
});

// ── History: what is recorded for delegates ────────────────────────────────────

it('records one view per successful delegate GET, a download with its id, denied on scope or act, and nothing for a 404', function () {
    $mandate = accessMandate(['dossier', 'documents']);
    $file = accessDocument($this->sale);
    $missing = accessDocument($this->sale, stored: false);
    $before = delegateAudits()->count();

    accessCall('d', "mandates/{$mandate->id}/sales/{$this->sale->id}/timeline")->assertOk();
    accessCall('d', "mandates/{$mandate->id}/documents")->assertOk();
    accessCall('d', "mandates/{$mandate->id}/documents/{$file->id}/download")->assertOk();
    accessCall('d', "mandates/{$mandate->id}/messages")->assertForbidden();
    test()->json('POST', "/api/patient/me/mandates/{$mandate->id}/documents", [], ['Authorization' => 'Bearer d'])->assertForbidden();
    accessCall('d', "mandates/{$mandate->id}/documents/{$missing->id}/download")->assertNotFound();
    accessCall('d', "mandates/{$mandate->id}/sales/{$this->herniaSale->id}")->assertNotFound();

    expect(delegateAudits()->count() - $before)->toBe(5);

    $events = collect(accessCall('p', 'access-history', ['actor_category' => 'delegate'])->json('data'))
        ->map(fn (array $event) => [$event['action'], $event['outcome'], $event['object']['category'], $event['object']['id']])
        ->take(5)->all();

    expect($events)->toBe([
        ['changed', 'denied', 'document', null],
        ['viewed', 'denied', 'message', null],
        ['downloaded', 'success', 'document', $file->id],
        ['viewed', 'success', 'document', null],
        ['viewed', 'success', 'dossier', $this->sale->id],
    ]);
});

it('records changes by a delegate as changed with the object id', function () {
    $mandate = accessMandate(['dossier', 'documents']);
    $mandate->update(['can_act' => true]);

    $id = test()->post("/api/patient/me/mandates/{$mandate->id}/documents", [
        'name' => 'Verwijsbrief', 'file' => UploadedFile::fake()->create('brief.pdf', 10, 'application/pdf'),
    ], ['Authorization' => 'Bearer d', 'Accept' => 'application/json'])->assertCreated()->json('id');

    $event = accessCall('p', 'access-history', ['action' => 'changed'])->json('data.0');

    expect([$event['actor'], $event['outcome'], $event['object'], $event['source']['type']])
        ->toBe([['category' => 'delegate', 'label' => 'Fictieve Gemachtigde'], 'success', ['category' => 'document', 'id' => $id], 'mandate_log']);
});

it('does not record views by the patient, and says so in meta', function () {
    accessMandate();
    $count = Activity::query()->where('type', 'system')->count();

    accessCall('p', "sales/{$this->sale->id}")->assertOk();
    accessCall('p', 'documents')->assertOk();

    $response = accessCall('p', 'access-history')->assertOk();

    expect(Activity::query()->where('type', 'system')->count())->toBe($count)
        ->and($response->json('meta.not_recorded'))->toBe(PatientAccessHistoryService::NOT_RECORDED)
        ->and($response->json('meta.not_recorded'))->toContain('Inzage door de patiënt zelf en gewone inzage door medewerkers wordt niet vastgelegd')
        ->and($response->json('meta.retention'))->toBe(PatientAccessHistoryService::RETENTION)
        ->and($response->json('meta.actor_labels'))->toBe(PatientAccessHistoryService::ACTOR_LABELS);
});

// ── History: impersonation and records from before ticket 25 ──────────────────

it('shows impersonation sessions as staff of the department, never with name, e-mail, IP, user agent or session id', function () {
    $started = impersonate($this->patient, 'start');
    impersonate($this->patient, 'stop');
    $admin = getDefaultAdmin();

    $response = accessCall('p', 'access-history')->assertOk();
    $events = $response->json('data');

    expect(array_map(fn (array $event) => [$event['action'], $event['outcome'], $event['actor'], $event['source']['type']], $events))->toBe([
        ['impersonation', 'stopped', ['category' => 'staff', 'label' => 'Medewerker Privatescan'], 'impersonation_log'],
        ['impersonation', 'started', ['category' => 'staff', 'label' => 'Medewerker Privatescan'], 'impersonation_log'],
    ])
        ->and($events[1]['source']['id'])->toBe($started->id)
        ->and($response->getContent())->not->toContain($admin->email, (string) $admin->name, '203.0.113.9', 'GeheimeBrowser', (string) $started->additional['session_id']);

    // Every sale of the patient is Herniapoli: Herniapoli staff.
    $this->sale->update(['department_id' => Department::findHerniaId()]);
    expect(accessCall('p', 'access-history')->json('data.0.actor.label'))->toBe('Medewerker Herniapoli');
});

it('reads mandate records from before the event code with the right kind and actor', function () {
    $mandate = PatientMandate::factory()->active($this->delegate)->create([
        'person_id' => $this->patient->id, 'sales_lead_id' => $this->sale->id, 'recipient_name' => 'Oude Gemachtigde',
    ]);
    $legacy = fn (string $what, Person $actor) => Activity::query()->create([
        'type'       => 'system', 'is_done' => 1, 'title' => "Machtiging Oude Gemachtigde: {$what}", 'person_id' => $this->patient->id,
        'additional' => [
            'mandate_id'  => $mandate->id, 'sales_lead_id' => $this->sale->id, 'permissions' => ['dossier'], 'can_act' => false,
            'valid_until' => '2027-06-30T23:59:59+02:00', 'actor' => ['type' => 'patient_portal', 'person_id' => $actor->id, 'name' => $actor->name],
        ],
    ]);

    $legacy('uitnodiging verstuurd', $this->patient);
    $legacy('uitnodiging opnieuw verstuurd', $this->patient);
    $legacy('geaccepteerd', $this->delegate);
    $legacy('document 77 geüpload namens de patiënt', $this->delegate);
    $legacy('gesprek 12 gestart namens de patiënt', $this->delegate);
    $legacy('ingetrokken', $this->delegate);

    $events = collect(accessCall('p', 'access-history')->json('data'));

    expect($events->map(fn (array $event) => [$event['action'], $event['outcome'], $event['actor']['category'], $event['actor']['label'], $event['object']])->all())->toBe([
        ['mandate_revoked', 'success', 'delegate', 'Oude Gemachtigde', ['category' => 'mandate', 'id' => $mandate->id]],
        ['changed', 'success', 'delegate', 'Oude Gemachtigde', ['category' => 'conversation', 'id' => 12]],
        ['changed', 'success', 'delegate', 'Oude Gemachtigde', ['category' => 'document', 'id' => 77]],
        ['mandate_granted', 'success', 'delegate', 'Oude Gemachtigde', ['category' => 'mandate', 'id' => $mandate->id]],
        ['invitation', 'resent', 'patient', (string) $this->patient->name, ['category' => 'mandate', 'id' => $mandate->id]],
        ['invitation', 'sent', 'patient', (string) $this->patient->name, ['category' => 'mandate', 'id' => $mandate->id]],
    ])
        ->and($events->first()['valid_until'])->toBe('2027-06-30T23:59:59+02:00');
});

// ── Filters ────────────────────────────────────────────────────────────────────

it('combines the filters as AND', function () {
    $mandate = accessMandate();
    $hernia = PatientMandate::factory()->active($this->delegate)->create(['person_id' => $this->patient->id, 'sales_lead_id' => $this->herniaSale->id, 'permissions' => ['dossier']]);
    accessCall('d', "mandates/{$mandate->id}/sales/{$this->sale->id}")->assertOk();
    accessCall('d', "mandates/{$mandate->id}/messages")->assertForbidden();
    accessCall('d', "mandates/{$hernia->id}/sales/{$this->herniaSale->id}")->assertOk();
    impersonate($this->patient, 'start');

    expect(accessEvents(['sale_id' => $this->sale->id, 'actor_category' => 'delegate', 'action' => 'viewed']))->toBe([
        ['viewed', 'denied', 'delegate'],
        ['viewed', 'success', 'delegate'],
    ])
        ->and(accessEvents(['sale_id' => $this->sale->id, 'actor_category' => 'delegate', 'action' => 'viewed', 'outcome' => 'denied']))->toBe([['viewed', 'denied', 'delegate']])
        ->and(accessEvents(['sale_id' => $this->herniaSale->id, 'action' => 'viewed']))->toBe([['viewed', 'success', 'delegate']])
        // An impersonation session covers every sale.
        ->and(accessEvents(['sale_id' => $this->herniaSale->id, 'actor_category' => 'staff']))->toBe([['impersonation', 'started', 'staff']])
        ->and(accessEvents(['actor_category' => 'patient']))->toBe([['invitation', 'sent', 'patient']])
        ->and(accessEvents(['actor_category' => 'patient', 'action' => 'viewed']))->toBe([]);
});

it('takes from and to as calendar days in Europe/Amsterdam', function () {
    $mandate = accessMandate();
    // 29 December 23:30 in Amsterdam is 22:30 UTC: still the 29th.
    $this->travelTo(CarbonImmutable::parse('2026-12-29 23:30:00', 'Europe/Amsterdam'));
    accessCall('d', "mandates/{$mandate->id}/sales/{$this->sale->id}")->assertOk();
    // 30 December 00:30 in Amsterdam is 29 December 23:30 UTC: already the 30th.
    $this->travelTo(CarbonImmutable::parse('2026-12-30 00:30:00', 'Europe/Amsterdam'));
    accessCall('d', "mandates/{$mandate->id}/documents")->assertOk();

    $times = fn (array $query) => collect(accessCall('p', 'access-history', $query + ['action' => 'viewed'])->json('data'))->pluck('occurred_at')->all();

    expect($times(['from' => '2026-12-29', 'to' => '2026-12-29']))->toBe(['2026-12-29T23:30:00+01:00'])
        ->and($times(['from' => '2026-12-30']))->toBe(['2026-12-30T00:30:00+01:00'])
        ->and($times(['to' => '2026-12-30']))->toHaveCount(2);
});

it('refuses invalid filters with a message on the right field', function (array $query, string $field) {
    accessCall('p', 'access-history', $query)->assertUnprocessable()->assertJsonValidationErrors([$field])
        ->assertJsonMissingValidationErrors(array_values(array_diff(['to', 'from', 'action', 'outcome', 'actor_category', 'sale_id', 'per_page'], [$field])));
})->with([
    'to before from'          => [['from' => '2026-12-30', 'to' => '2026-12-29'], 'to'],
    'from not a day'          => [['from' => '30-12-2026'], 'from'],
    'unknown action'          => [['action' => 'opened'], 'action'],
    'unknown outcome'         => [['outcome' => 'maybe'], 'outcome'],
    'unknown actor'           => [['actor_category' => 'clinic'], 'actor_category'],
    'unknown sale'            => [['sale_id' => 999999], 'sale_id'],
    'too many per page'       => [['per_page' => 101], 'per_page'],
]);

// ── Paging ─────────────────────────────────────────────────────────────────────

it('pages by id with before, without doubles or gaps when events are added while paging', function () {
    $mandate = accessMandate();

    foreach (range(1, 4) as $i) {
        accessCall('d', "mandates/{$mandate->id}/sales/{$this->sale->id}")->assertOk();
    }

    $all = collect(accessCall('p', 'access-history', ['per_page' => 100])->json('data'))->pluck('id')->all();
    expect($all)->toHaveCount(6);

    $first = accessCall('p', 'access-history', ['per_page' => 2])->assertOk();
    // New events while paging.
    accessCall('d', "mandates/{$mandate->id}/documents")->assertOk();
    accessCall('d', "mandates/{$mandate->id}/documents")->assertOk();

    $seen = collect($first->json('data'))->pluck('id');
    $cursor = $first->json('meta.next_before');

    while ($cursor !== null) {
        $page = accessCall('p', 'access-history', ['per_page' => 2, 'before' => $cursor])->assertOk();
        $seen = $seen->merge(collect($page->json('data'))->pluck('id'));
        $cursor = $page->json('meta.next_before');
    }

    expect($seen->all())->toBe($all)
        ->and($first->json('meta.per_page'))->toBe(2);
});

// ── Authorization ──────────────────────────────────────────────────────────────

it('shows a patient nothing of another patient, and nothing internal', function () {
    $mandate = accessMandate();
    $file = accessDocument($this->sale);
    accessCall('d', "mandates/{$mandate->id}/documents/{$file->id}/download")->assertOk();
    impersonate($this->patient, 'start');
    app(InsuranceAuditLogger::class)->record(InsuranceAuditLogger::ACTION_UPDATED, InsuranceAuditLogger::SUBJECT_PERSON, $this->patient->id, ['health_insurer']);

    accessCall('x', 'access-history', ['sale_id' => $this->sale->id])->assertUnprocessable()->assertJsonValidationErrors(['sale_id']);
    expect(accessCall('x', 'access-history')->assertOk()->json('data'))->toBe([])
        ->and(collect(accessCall('x', 'access')->json('data'))->pluck('sale.id')->all())->toBe([(string) $this->otherSale->id]);

    $content = accessCall('p', 'access-history', ['per_page' => 100])->assertOk()->getContent()
        .accessCall('p', 'access')->getContent();

    expect($content)->not->toContain('Geheim doel', 'geheime-uitslag', '127.0.0.1', '203.0.113.9', 'Verzekering', 'health_insurer', '"ip"', '"audit"', 'd@example.com');
});

it('closes both routes for an API key, the delegate route and a clinic account', function () {
    $mandate = accessMandate();
    User::factory()->create(['keycloak_user_id' => 'kc-clinic', 'status' => 1]);

    foreach (['access', 'access-history'] as $path) {
        test()->getJson("/api/patient/me/{$path}", ['X-API-KEY' => 'test-api-key'])->assertUnauthorized();
        test()->getJson("/api/patient/kc-p/{$path}", ['X-API-KEY' => 'test-api-key'])->assertNotFound();
        accessCall('d', "mandates/{$mandate->id}/{$path}")->assertNotFound();
        accessCall('clinic', $path)->assertForbidden();
    }
});

// ── GET actions stays task based ───────────────────────────────────────────────

it('returns the same open actions after invitation, acceptance, views and revoke', function () {
    app(PatientDocumentRequestService::class)->request($this->sale, $this->patient, DocumentType::factory()->create(['name' => 'Verwijsbrief']), '2027-01-15', null);
    $baseline = accessCall('p', 'actions')->assertOk()->json();
    expect($baseline['data'])->toHaveCount(1);

    $mandate = accessMandate(['dossier']);
    $delegateBaseline = accessCall('d', "mandates/{$mandate->id}/actions")->assertOk()->json();
    accessCall('d', "mandates/{$mandate->id}/sales/{$this->sale->id}")->assertOk();
    expect(accessCall('p', 'actions')->json())->toBe($baseline)
        ->and(accessCall('d', "mandates/{$mandate->id}/actions")->json())->toBe($delegateBaseline)
        ->and($delegateBaseline['data'])->toBe($baseline['data']);

    test()->json('POST', "/api/patient/me/mandates/{$mandate->id}/revoke", [], ['Authorization' => 'Bearer p'])->assertOk();
    expect(accessCall('p', 'actions')->json())->toBe($baseline);
});

// ── The audit records themselves ──────────────────────────────────────────────

it('keeps the view records append-only, without link to person or order, for global admins only and out of any purge', function () {
    $this->withoutMiddleware(CanInstall::class);
    $mandate = accessMandate();
    accessCall('d', "mandates/{$mandate->id}/sales/{$this->sale->id}")->assertOk();
    $audit = delegateAudits()->latest('id')->firstOrFail();

    expect([$audit->person_id, $audit->order_id, $audit->sales_lead_id, $audit->lead_id])->toBe([null, null, null, null])
        ->and([$audit->additional['subject_type'], $audit->additional['subject_id']])->toBe(['person', $this->patient->id])
        ->and($audit->title)->not->toContain('Geheim doel')
        ->and(fn () => $audit->update(['title' => 'Anders']))->toThrow(Exception::class)
        ->and(fn () => $audit->delete())->toThrow(Exception::class)
        ->and(fn () => Activity::query()->create(['type' => 'system', 'title' => 'nep', 'additional' => ['audit' => Activity::AUDIT_MANDATE_ACCESS]]))->toThrow(Exception::class);

    $this->actingAs(getDefaultAdmin(), 'user');
    $ids = collect($this->getJson(route('admin.settings.audit_log.index', ['filters' => ['audit' => ['mandate_access']]]), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json('records'))->pluck('id');
    expect($ids->all())->toContain($audit->id);

    $this->withoutVite()->get(route('admin.activities.edit', $audit->id))->assertOk();
    $role = Role::create(['name' => 'Fictieve medewerker', 'permission_type' => 'custom', 'permissions' => ['activities', 'activities.edit']]);
    $this->actingAs(makeUser(['role_id' => $role->id, 'view_permission' => 'global']), 'user');
    $this->get(route('admin.activities.edit', $audit->id))->assertForbidden();
    $this->getJson(route('admin.settings.audit_log.index'), ['X-Requested-With' => 'XMLHttpRequest'])->assertForbidden();

    $this->travelTo(now()->addYears(30));
    $this->artisan('crm:purge-insurance-history')->assertSuccessful();
    expect(Activity::query()->whereKey($audit->id)->exists())->toBeTrue();
});
