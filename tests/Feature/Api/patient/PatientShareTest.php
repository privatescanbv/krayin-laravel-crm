<?php

use App\Enums\PipelineStage;
use App\Mail\PatientShareInvitationMail;
use App\Mail\TwoFactorCodeMail;
use App\Models\Clinic;
use App\Models\DocumentType;
use App\Models\Inkoop\InkoopInvoice;
use App\Models\PatientAddressBookContact;
use App\Models\PatientMandate;
use App\Models\PatientShare;
use App\Models\SalesLead;
use App\Services\PatientPortal\PatientShareService;
use Carbon\CarbonImmutable;
use Database\Seeders\TestSeeder;
use Illuminate\Encryption\Encrypter;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Webkul\Activity\Models\Activity;
use Webkul\Activity\Models\File as ActivityFile;
use Webkul\Contact\Models\Person;

/*
 * Ticket PatientPortaal 26: shares of published reports with a self-chosen recipient. P is the patient with sale S and
 * published reports A and B, Q another patient, D a delegate of P. Full middleware stack (no withoutMiddleware),
 * Socialite mocked, real share logic; fictitious data. "Now" is 2027-01-04 10:00 Europe/Amsterdam (09:00 UTC).
 */

beforeEach(function () {
    $this->seed(TestSeeder::class);
    config(['api.keys' => ['test-api-key'], 'services.portal.patient.web_url' => 'https://portaal.example.test']);
    Mail::fake();
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2027-01-04 09:00:00', 'UTC'));

    $provider = Mockery::mock();
    $provider->shouldReceive('userFromToken')->andReturnUsing(function (string $token) {
        $user = new SocialiteUser;
        $user->setRaw(['sub' => "kc-{$token}"]);

        return $user->map(['id' => "kc-{$token}", 'email' => "{$token}@example.com"]);
    });
    Socialite::shouldReceive('driver')->with('keycloak')->andReturn($provider);

    $this->patient = Person::factory()->create(['keycloak_user_id' => 'kc-p']);
    $this->other = Person::factory()->create(['keycloak_user_id' => 'kc-q']);
    $this->delegate = Person::factory()->create(['keycloak_user_id' => 'kc-d']);
    $this->sale = shareSale($this->patient);
    $this->reportA = shareReport($this->patient, $this->sale, 'MRI-verslag knie');
    $this->reportB = shareReport($this->patient, $this->sale, 'Onderzoeksrapport rug');
});

function shareSale(Person $person): SalesLead
{
    $sale = SalesLead::factory()->create(['pipeline_stage_id' => PipelineStage::SALES_IN_BEHANDELING->id()]);
    $sale->persons()->attach($person->id);

    return $sale;
}

/**
 * A file activity with a PDF, published to $publishTo unless null; type "Verslagen" unless another type id is given.
 */
function shareReport(?Person $publishTo, ?SalesLead $sale, string $title = 'Verslag', ?int $typeId = null): ActivityFile
{
    $activity = Activity::query()->create([
        'title'            => $title,
        'type'             => 'file',
        'is_done'          => 1,
        'sales_lead_id'    => $sale?->id,
        'document_type_id' => $typeId ?? DocumentType::idForKey(DocumentType::KEY_REPORT),
    ]);

    if ($publishTo !== null) {
        $activity->portalPersons()->attach($publishTo->id);
    }

    $file = ActivityFile::query()->create(['name' => 'verslag-fictief.pdf', 'path' => "activities/{$activity->id}/verslag-fictief.pdf", 'activity_id' => $activity->id]);
    Storage::disk('local')->put($file->path, '%PDF-1.4 fictief verslag');

    return $file;
}

function shareCall(string $as, string $method, string $path, array $data = []): TestResponse
{
    return test()->json($method, "/api/patient/me/{$path}", $data, ['Authorization' => "Bearer {$as}"]);
}

function linkCall(string $path, array $data): TestResponse
{
    return test()->postJson("/api/share-links/{$path}", $data, ['X-API-KEY' => 'test-api-key']);
}

function sharePayload(array $overrides = []): array
{
    return $overrides + [
        'document_ids' => [test()->reportA->id, test()->reportB->id],
        'name'         => 'Fictieve Huisarts',
        'email'        => 'huisarts@example.com',
        'purpose'      => 'Bespreken bij de huisarts',
        'actions'      => ['view', 'download'],
        'confirmed'    => true,
    ];
}

function createShare(array $overrides = []): int
{
    return shareCall('p', 'POST', 'shares', sharePayload($overrides))->assertCreated()->json('data.id');
}

/**
 * The link token of the last invitation mail.
 */
function shareLinkToken(): string
{
    preg_match('/token=([A-Za-z0-9]+)/', Mail::sent(PatientShareInvitationMail::class)->last()->renderedHtml, $match);

    return $match[1];
}

/**
 * @return Collection<int, TwoFactorCodeMail>
 */
function shareCodeMails(): Collection
{
    return Mail::sent(TwoFactorCodeMail::class)->filter(fn (TwoFactorCodeMail $mail) => $mail::class === TwoFactorCodeMail::class)->values();
}

function lastShareCode(): string
{
    preg_match('/>(\d{6})</', shareCodeMails()->last()->renderedHtml, $match);

    return $match[1];
}

/**
 * Link, code and verify as the recipient: the access token.
 */
function openShare(?string $token = null): string
{
    $token ??= shareLinkToken();
    linkCall('code', ['token' => $token])->assertStatus(202);

    return linkCall('verify', ['token' => $token, 'code' => lastShareCode()])->assertOk()->json('data.access_token');
}

/**
 * @return Collection<int, Activity>
 */
function shareAudits(): Collection
{
    return Activity::query()->where('additional->audit', Activity::AUDIT_SHARE_ACCESS)->orderBy('id')->get();
}

/**
 * @return Collection<int, Activity>
 */
function shareLogbook(): Collection
{
    return Activity::query()->where('person_id', test()->patient->id)->whereNotNull('additional->share_id')->orderBy('id')->get();
}

// ─── Criterion 1: share one or more published reports, explicit confirmation ─────────────────────────────────────────

it('shares two published reports with the GP and records the confirmation (1)', function () {
    $response = shareCall('p', 'POST', 'shares', sharePayload())->assertCreated();

    $response->assertJsonPath('data.recipient', ['name' => 'Fictieve Huisarts', 'email' => 'huisarts@example.com', 'contact_id' => null])
        ->assertJsonPath('data.purpose', 'Bespreken bij de huisarts')
        ->assertJsonPath('data.purpose_unreadable', false)
        ->assertJsonPath('data.actions', ['view', 'download'])
        ->assertJsonPath('data.documents', [
            ['id' => $this->reportA->id, 'label' => 'MRI-verslag knie', 'sale_id' => $this->sale->id, 'available' => true],
            ['id' => $this->reportB->id, 'label' => 'Onderzoeksrapport rug', 'sale_id' => $this->sale->id, 'available' => true],
        ])
        ->assertJsonPath('data.granted_at', '2027-01-04T10:00:00+01:00')
        ->assertJsonPath('data.confirmed_at', '2027-01-04T10:00:00+01:00')
        ->assertJsonPath('data.valid_until', '2027-01-11T10:00:00+01:00')
        ->assertJsonPath('data.status', 'active')
        ->assertJsonPath('data.revoked_at', null);

    Mail::assertSent(PatientShareInvitationMail::class, 1);
    Mail::assertSent(PatientShareInvitationMail::class, fn (PatientShareInvitationMail $mail) => $mail->hasTo('huisarts@example.com'));
    expect(PatientShare::query()->sole()->confirmed_at->toIso8601String())->toBe('2027-01-04T09:00:00+00:00');
});

it('shares with any self-chosen recipient, not only medical professionals (1)', function (string $name, string $email) {
    shareCall('p', 'POST', 'shares', sharePayload(['name' => $name, 'email' => $email]))->assertCreated()
        ->assertJsonPath('data.recipient.name', $name);
})->with([
    'specialist'  => ['Fictieve Specialist', 'specialist@example.com'],
    'partner'     => ['Fictieve Partner', 'partner@example.com'],
    'familielid'  => ['Fictief Familielid', 'familie@example.org'],
    'other'       => ['Fictieve Buurvrouw', 'buur@voorbeeld.nl'],
]);

it('refuses a share without explicit confirmation (1)', function (array $confirmation) {
    shareCall('p', 'POST', 'shares', array_diff_key(sharePayload(), ['confirmed' => true]) + $confirmation)
        ->assertUnprocessable()->assertJsonValidationErrors(['confirmed' => 'Bevestig dat u deze documenten wilt delen.']);

    expect(PatientShare::query()->count())->toBe(0);
    Mail::assertNothingSent();
})->with([
    'missing' => [[]],
    'false'   => [['confirmed' => false]],
]);

it('copies name and address of an own address book contact, never of another patient (1)', function () {
    $own = PatientAddressBookContact::query()->create(['person_id' => $this->patient->id, 'name' => 'Fictieve Zus', 'email' => 'zus@example.com']);
    $foreign = PatientAddressBookContact::query()->create(['person_id' => $this->other->id, 'name' => 'Ander', 'email' => 'ander@example.com']);
    $payload = array_diff_key(sharePayload(), ['name' => 1, 'email' => 1]);

    shareCall('p', 'POST', 'shares', $payload + ['contact_id' => $own->id])->assertCreated()
        ->assertJsonPath('data.recipient', ['name' => 'Fictieve Zus', 'email' => 'zus@example.com', 'contact_id' => $own->id]);
    shareCall('p', 'POST', 'shares', $payload + ['contact_id' => $foreign->id])->assertUnprocessable()->assertJsonValidationErrors('contact_id');
});

it('returns the active share for the same request, without a second mail (1, 12)', function () {
    $id = createShare();

    shareCall('p', 'POST', 'shares', sharePayload(['document_ids' => [$this->reportB->id, $this->reportA->id]]))->assertOk()->assertJsonPath('data.id', $id);

    Mail::assertSent(PatientShareInvitationMail::class, 1);
    expect(PatientShare::query()->count())->toBe(1)->and(shareLogbook())->toHaveCount(1);

    // Other actions are another share.
    shareCall('p', 'POST', 'shares', sharePayload(['actions' => ['view']]))->assertCreated();
});

it('limits the documents per share and the shares per day (1)', function () {
    $ids = collect(range(1, 21))->map(fn () => shareReport($this->patient, $this->sale)->id)->all();
    shareCall('p', 'POST', 'shares', sharePayload(['document_ids' => $ids]))->assertUnprocessable()->assertJsonValidationErrors('document_ids');

    foreach (range(1, 10) as $n) {
        createShare(['email' => "ontvanger{$n}@example.com"]);
    }

    shareCall('p', 'POST', 'shares', sharePayload(['email' => 'elfde@example.com']))->assertStatus(429);
    expect(PatientShare::query()->count())->toBe(10);
});

// ─── Criterion 2: only the selected documents, nothing else ──────────────────────────────────────────────────────────

it('shows the recipient only the selected documents after a valid code (2)', function () {
    $notShared = shareReport($this->patient, $this->sale, 'Ander verslag');
    createShare();
    $access = openShare();

    linkCall('documents', ['access_token' => $access])->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.id', $this->reportA->id)
        ->assertJsonPath('data.1.id', $this->reportB->id)
        ->assertJsonPath('meta.actions', ['view', 'download'])
        ->assertJsonMissingPath('data.0.sale');

    linkCall("documents/{$notShared->id}/view", ['access_token' => $access])->assertNotFound();
    linkCall("documents/{$notShared->id}/download", ['access_token' => $access])->assertNotFound();
});

it('never gives access across shares, patients or delegates (2)', function () {
    $reportC = shareReport($this->patient, $this->sale, 'Verslag C');
    $shareX = createShare(['document_ids' => [$this->reportA->id]]);
    $accessX = openShare();
    createShare(['document_ids' => [$reportC->id], 'email' => 'tweede@example.com']);

    // Access of share X on the document of share Y.
    linkCall("documents/{$reportC->id}/view", ['access_token' => $accessX])->assertNotFound();

    // Another patient reads or revokes the share.
    shareCall('q', 'GET', "shares/{$shareX}")->assertNotFound();
    shareCall('q', 'POST', "shares/{$shareX}/revoke")->assertNotFound();
    shareCall('q', 'GET', 'shares')->assertOk()->assertJsonCount(0, 'data');
    expect(PatientShare::query()->find($shareX)->revoked_at)->toBeNull();

    // The API key is no patient; shares are not in the delegate group.
    $this->getJson('/api/patient/me/shares', ['X-API-KEY' => 'test-api-key'])->assertUnauthorized();
    $this->getJson("/api/patient/{$this->patient->keycloak_user_id}/shares", ['X-API-KEY' => 'test-api-key'])->assertNotFound();
    $mandate = PatientMandate::factory()->active($this->delegate)->create(['person_id' => $this->patient->id, 'sales_lead_id' => $this->sale->id, 'permissions' => ['dossier', 'documents']]);
    shareCall('d', 'GET', "mandates/{$mandate->id}/shares")->assertNotFound();
    shareCall('d', 'POST', "mandates/{$mandate->id}/shares", sharePayload())->assertNotFound();
    shareCall('d', 'GET', "shares/{$shareX}")->assertNotFound();

    // A Bearer token is refused on the recipient routes.
    $this->postJson('/api/share-links/documents', ['access_token' => $accessX], ['Authorization' => 'Bearer p'])->assertUnauthorized();
});

// ─── Criterion 3: the internal deeplink creates no share or right ───────────────────────────────────────────────────

it('keeps the download_url of documents an internal link for the patient only (3)', function () {
    $url = collect(shareCall('p', 'GET', 'documents')->assertOk()->json('data'))->firstWhere('id', $this->reportA->id)['download_url'];

    $this->get($url, ['Authorization' => 'Bearer p'])->assertOk();
    $this->get($url, ['Authorization' => 'Bearer q'])->assertForbidden();
    $this->getJson("/api/patient/me/documents/{$this->reportA->id}/download", ['Authorization' => 'Bearer q'])->assertNotFound();

    expect(PatientShare::query()->count())->toBe(0)->and(shareAudits())->toHaveCount(0)->and(shareLogbook())->toHaveCount(0);
});

// ─── Criterion 4: what cannot be shared, and the extensible allowlist ───────────────────────────────────────────────

it('refuses every document that is not a published report of the patient, per index (4)', function () {
    $type = fn (string $key) => DocumentType::idForKey($key);
    $refused = [
        'unpublished'      => shareReport(null, $this->sale),
        'other patient'    => shareReport($this->other, shareSale($this->other)),
        'financial'        => shareReport($this->patient, $this->sale, 'Factuur', $type(DocumentType::KEY_FINANCIAL)),
        'own upload'       => shareReport($this->patient, $this->sale, 'Eigen upload', $type(DocumentType::KEY_OWN_UPLOAD)),
        'prescription'     => shareReport($this->patient, $this->sale, 'Recept', $type(DocumentType::KEY_PRESCRIPTION)),
        'own type'         => shareReport($this->patient, $this->sale, 'Beelden', DocumentType::factory()->create(['show_in_patient_portal' => true])->id),
        'purchase invoice' => tap(shareReport($this->patient, $this->sale), fn (ActivityFile $file) => InkoopInvoice::query()->create([
            'clinic_id' => Clinic::factory()->create()->id, 'activity_id' => $file->activity_id, 'pdf_path' => 'inkoop_invoices/fictief.pdf', 'invoice_number' => 'FICTIEF-001',
        ])),
    ];
    $ids = [$this->reportA->id, ...collect($refused)->pluck('id')->all(), 999999];

    $response = shareCall('p', 'POST', 'shares', sharePayload(['document_ids' => $ids]))->assertUnprocessable();

    expect(array_keys($response->json('errors')))->toBe(collect(range(1, count($ids) - 1))->map(fn (int $i) => "document_ids.{$i}")->all())
        ->and(PatientShare::query()->count())->toBe(0);
    Mail::assertNothingSent();

    $documents = collect(shareCall('p', 'GET', 'documents')->assertOk()->json('data'))->pluck('is_shareable', 'id');
    expect($documents[$this->reportA->id])->toBeTrue()
        ->and($documents[$refused['financial']->id])->toBeFalse()
        ->and($documents[$refused['own upload']->id])->toBeFalse();
});

it('refuses reports of a type hidden in the portal (4)', function () {
    DocumentType::query()->where('key', DocumentType::KEY_REPORT)->update(['show_in_patient_portal' => false]);

    shareCall('p', 'POST', 'shares', sharePayload())->assertUnprocessable()->assertJsonValidationErrors(['document_ids.0', 'document_ids.1']);
});

it('extends the allowlist by config only, and denies everything without it (4)', function () {
    $prescription = shareReport($this->patient, $this->sale, 'Recept', DocumentType::idForKey(DocumentType::KEY_PRESCRIPTION));

    config(['patient_portal.shares.document_types' => ['report', 'prescription']]);
    createShare(['document_ids' => [$prescription->id]]);

    config(['patient_portal.shares.document_types' => []]);
    shareCall('p', 'POST', 'shares', sharePayload(['email' => 'ander@example.com']))->assertUnprocessable()->assertJsonValidationErrors(['document_ids.0', 'document_ids.1']);
    expect(collect(shareCall('p', 'GET', 'documents')->json('data'))->pluck('is_shareable')->unique()->all())->toBe([false]);
});

it('is never shareable for a delegate (4)', function () {
    $mandate = PatientMandate::factory()->active($this->delegate)->create(['person_id' => $this->patient->id, 'sales_lead_id' => $this->sale->id, 'permissions' => ['dossier', 'documents']]);

    $documents = shareCall('d', 'GET', "mandates/{$mandate->id}/documents")->assertOk()->json('data');

    expect($documents)->not->toBeEmpty()->and(collect($documents)->pluck('is_shareable')->unique()->all())->toBe([false]);
});

// ─── Criterion 5: revoke, expiry and withdrawn publication end access; history stays ────────────────────────────────

it('revokes a share: the link, code and access stop, repeating logs nothing (5)', function () {
    $id = createShare();
    $token = shareLinkToken();
    $access = openShare($token);

    shareCall('p', 'POST', "shares/{$id}/revoke")->assertOk()
        ->assertJsonPath('data.status', 'revoked')
        ->assertJsonPath('data.revoked_at', '2027-01-04T10:00:00+01:00');
    shareCall('p', 'POST', "shares/{$id}/revoke")->assertOk()->assertJsonPath('data.status', 'revoked');

    expect(shareLogbook()->pluck('additional.event')->all())->toBe(['share_granted', 'share_revoked']);

    $codes = shareCodeMails()->count();
    linkCall('documents', ['access_token' => $access])->assertNotFound();
    linkCall("documents/{$this->reportA->id}/download", ['access_token' => $access])->assertNotFound();
    linkCall('code', ['token' => $token])->assertStatus(202);
    linkCall('verify', ['token' => $token, 'code' => '123456'])->assertNotFound();
    expect(shareCodeMails()->count())->toBe($codes);

    // The same answers as for an unknown link.
    linkCall('verify', ['token' => 'onbekende-link', 'code' => '123456'])->assertNotFound();
    linkCall('documents', ['access_token' => 'onbekend'])->assertNotFound();
    shareCall('p', 'GET', 'shares?status=revoked')->assertJsonCount(1, 'data');
});

it('ends access after valid_until (5, 8)', function () {
    $id = createShare();
    $token = shareLinkToken();
    linkCall('code', ['token' => $token]);
    $code = lastShareCode();

    $this->travelTo(CarbonImmutable::parse('2027-01-11 09:00:01', 'UTC'));

    linkCall('verify', ['token' => $token, 'code' => $code])->assertNotFound();
    shareCall('p', 'GET', "shares/{$id}")->assertJsonPath('data.status', 'expired');
    shareCall('p', 'GET', 'shares?status=expired')->assertJsonCount(1, 'data');
    shareCall('p', 'GET', 'shares?status=active')->assertJsonCount(0, 'data');
});

it('never lets access outlive the share', function () {
    createShare(['valid_until' => '2027-01-04']);
    $access = openShare();
    expect(PatientShare::query()->sole()->access_expires_at->toIso8601String())->toBe('2027-01-04T09:30:00+00:00');

    $this->travelTo(CarbonImmutable::parse('2027-01-04 09:31:00', 'UTC'));
    linkCall('documents', ['access_token' => $access])->assertNotFound();
});

it('blocks a document whose publication or type is withdrawn, for list and download (5)', function () {
    $id = createShare();
    $access = openShare();

    $this->reportA->activity->portalPersons()->detach($this->patient->id);

    linkCall('documents', ['access_token' => $access])->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $this->reportB->id);
    linkCall("documents/{$this->reportA->id}/download", ['access_token' => $access])->assertNotFound();
    shareCall('p', 'GET', "shares/{$id}")->assertJsonPath('data.documents.0.available', false)->assertJsonPath('data.documents.1.available', true);

    config(['patient_portal.shares.document_types' => []]);
    linkCall('documents', ['access_token' => $access])->assertOk()->assertJsonCount(0, 'data');
    linkCall("documents/{$this->reportB->id}/view", ['access_token' => $access])->assertNotFound();
});

it('keeps the share and its records when a file is deleted (5, 6 fixed requirement)', function () {
    $id = createShare();
    $this->reportA->delete();

    shareCall('p', 'GET', "shares/{$id}")->assertOk()->assertJsonPath('data.documents.0', ['id' => $this->reportA->id, 'label' => null, 'sale_id' => $this->sale->id, 'available' => false]);
    expect(shareLogbook()->sole()->additional['document_ids'])->toBe([$this->reportA->id, $this->reportB->id]);

    PatientShare::query()->whereKey($id)->delete();
    expect(shareLogbook()->sole()->additional)->toMatchArray(['share_id' => $id, 'recipient_name' => 'Fictieve Huisarts']);
});

it('stops a share when the patient no longer has a portal account', function () {
    createShare();
    $token = shareLinkToken();
    $access = openShare($token);

    DB::table('persons')->where('id', $this->patient->id)->update(['keycloak_user_id' => null]);

    linkCall('documents', ['access_token' => $access])->assertNotFound();
    linkCall('verify', ['token' => $token, 'code' => '000000'])->assertNotFound();
});

// ─── Criterion 6: view or download only ─────────────────────────────────────────────────────────────────────────────

it('streams view inline and download as attachment (6)', function () {
    createShare();
    $access = openShare();

    $view = linkCall("documents/{$this->reportA->id}/view", ['access_token' => $access])->assertOk();
    $download = linkCall("documents/{$this->reportA->id}/download", ['access_token' => $access])->assertOk();

    expect($view->headers->get('Content-Disposition'))->toStartWith('inline')
        ->and($download->headers->get('Content-Disposition'))->toStartWith('attachment')
        ->and($download->streamedContent())->toBe('%PDF-1.4 fictief verslag');
});

it('refuses download without the download action and records it (6)', function () {
    createShare(['actions' => ['view']]);
    $access = openShare();

    linkCall('documents', ['access_token' => $access])->assertOk()->assertJsonPath('data.0.download_url', null);
    linkCall("documents/{$this->reportA->id}/download", ['access_token' => $access])->assertForbidden();
    linkCall("documents/{$this->reportA->id}/view", ['access_token' => $access])->assertOk();

    expect(shareAudits()->filter(fn (Activity $row) => $row->additional['event'] === 'downloaded' && $row->additional['outcome'] === 'denied'))->toHaveCount(1);
});

it('requires view in the actions and allows nothing but view and download (6)', function (array $actions, string $field) {
    shareCall('p', 'POST', 'shares', sharePayload(['actions' => $actions]))->assertUnprocessable()->assertJsonValidationErrors($field);
})->with([
    'download only' => [['download'], 'actions'],
    'edit'          => [['view', 'edit'], 'actions.1'],
    'empty'         => [[], 'actions'],
]);

it('has no write routes and the access token works nowhere else (6)', function () {
    createShare();
    $access = openShare();

    $this->putJson("/api/share-links/documents/{$this->reportA->id}", ['access_token' => $access], ['X-API-KEY' => 'test-api-key'])->assertNotFound();
    $this->deleteJson("/api/share-links/documents/{$this->reportA->id}/download", ['access_token' => $access], ['X-API-KEY' => 'test-api-key'])->assertMethodNotAllowed();
    expect($this->getJson('/api/patient/me/documents', ['Authorization' => "Bearer {$access}"])->status())->toBeIn([401, 403, 404])
        ->and($this->getJson("/api/patient/me/sales/{$this->sale->id}", ['X-API-KEY' => 'test-api-key', 'Authorization' => "Bearer {$access}"])->status())->toBeIn([401, 403, 404]);
});

// ─── Criterion 7: audit without medical content ─────────────────────────────────────────────────────────────────────

it('logs grant and revoke on the patient without purpose, address, token or title (7)', function () {
    $id = createShare();
    $token = shareLinkToken();
    shareCall('p', 'POST', "shares/{$id}/revoke")->assertOk();

    [$granted, $revoked] = shareLogbook()->all();
    expect($granted->type->value)->toBe('system')
        ->and($granted->title)->toBe('Gedeeld met Fictieve Huisarts: gedeeld')
        ->and($granted->additional)->toMatchArray([
            'event'          => 'share_granted',
            'share_id'       => $id,
            'recipient_name' => 'Fictieve Huisarts',
            'document_ids'   => [$this->reportA->id, $this->reportB->id],
            'sales_lead_ids' => [$this->sale->id],
            'actions'        => ['view', 'download'],
            'valid_until'    => '2027-01-11T09:00:00+00:00',
            'confirmed_at'   => '2027-01-04T09:00:00+00:00',
            'actor'          => ['type' => 'patient', 'person_id' => $this->patient->id, 'name' => (string) $this->patient->name],
        ])
        ->and($revoked->additional['event'])->toBe('share_revoked');

    $everything = json_encode(Activity::query()->where('type', 'system')->get(['title', 'comment', 'additional'])->toArray());
    expect($everything)->not->toContain('Bespreken bij de huisarts')->not->toContain('huisarts@example.com')
        ->not->toContain($token)->not->toContain('MRI-verslag')->not->toContain('Onderzoeksrapport');
});

it('records every access of the recipient as restricted audit share_access (7)', function () {
    $id = createShare(['actions' => ['view']]);
    $token = shareLinkToken();
    linkCall('code', ['token' => $token]);
    linkCall('verify', ['token' => $token, 'code' => 'fout00'])->assertUnprocessable();
    $access = linkCall('verify', ['token' => $token, 'code' => lastShareCode()])->assertOk()->json('data.access_token');
    linkCall('documents', ['access_token' => $access])->assertOk();
    linkCall("documents/{$this->reportA->id}/view", ['access_token' => $access])->assertOk();
    linkCall("documents/{$this->reportA->id}/download", ['access_token' => $access])->assertForbidden();

    $audits = shareAudits();
    expect($audits->map(fn (Activity $row) => $row->additional['event'].':'.$row->additional['outcome'])->all())->toBe([
        'share_code:sent', 'share_opened:denied', 'share_opened:success', 'viewed:success', 'viewed:success', 'downloaded:denied',
    ])
        ->and($audits->pluck('person_id')->unique()->all())->toBe([null])
        ->and($audits->pluck('audit_subject')->unique()->all())->toBe(["person:{$this->patient->id}"])
        ->and($audits->every(fn (Activity $row) => $row->isRestrictedAudit()))->toBeTrue()
        ->and(Activity::query()->restrictedAudit()->count())->toBe(6)
        ->and($audits[3]->additional)->toMatchArray(['share_id' => $id, 'recipient_name' => 'Fictieve Huisarts', 'object' => ['category' => 'share', 'id' => $id]])
        ->and($audits[4]->additional['object'])->toBe(['category' => 'document', 'id' => $this->reportA->id]);

    $everything = json_encode($audits->map->only(['title', 'additional'])->all());
    expect($everything)->not->toContain('Bespreken')->not->toContain('huisarts@example.com')->not->toContain($token)
        ->not->toContain($access)->not->toContain('MRI-verslag');

    // Append-only and not to be forged.
    expect(fn () => $audits->first()->update(['title' => 'nep']))->toThrow(Exception::class)
        ->and(fn () => Activity::query()->create(['type' => 'system', 'title' => 'nep', 'additional' => ['audit' => Activity::AUDIT_SHARE_ACCESS]]))->toThrow(Exception::class);
});

it('shows share events in the access history of the patient without document names (7)', function () {
    $id = createShare();
    $access = openShare();
    linkCall("documents/{$this->reportA->id}/download", ['access_token' => $access])->assertOk();

    $history = shareCall('p', 'GET', 'access-history')->assertOk()->json('data');
    $download = collect($history)->firstWhere('action', 'downloaded');

    expect(collect($history)->pluck('action')->all())->toBe(['downloaded', 'share_opened', 'share_code', 'share_granted'])
        ->and($download)->toMatchArray([
            'source'   => ['type' => 'access_log', 'id' => $download['id']],
            'actor'    => ['category' => 'share_recipient', 'label' => 'Fictieve Huisarts'],
            'outcome'  => 'success',
            'object'   => ['category' => 'document', 'id' => $this->reportA->id],
            'share_id' => $id,
        ])
        ->and(collect($history)->last()['actor'])->toBe(['category' => 'patient', 'label' => (string) $this->patient->name])
        ->and(json_encode($history))->not->toContain('MRI-verslag')->not->toContain('huisarts@example.com');

    shareCall('p', 'GET', "access-history?sale_id={$this->sale->id}&actor_category=share_recipient")->assertOk()->assertJsonCount(3, 'data');
    shareCall('q', 'GET', 'access-history')->assertOk()->assertJsonCount(0, 'data');
});

it('keeps titles, types, numbers and medical text out of the mails (7)', function () {
    createShare();
    linkCall('code', ['token' => shareLinkToken()]);

    $invitation = Mail::sent(PatientShareInvitationMail::class)->sole();
    $body = $invitation->subjectLine.$invitation->renderedHtml.shareCodeMails()->sole()->renderedHtml;

    expect($invitation->renderedHtml)->toContain('Fictieve Huisarts')->toContain('11-01-2027')
        ->toContain('https://portaal.example.test/gedeeld?token=')
        ->and($body)->not->toContain('MRI')->not->toContain('Onderzoeksrapport')->not->toContain('Verslag')
        ->not->toContain('verslag')->not->toContain('Bespreken')->not->toContain(' 2 ');
});

// ─── Criterion 8: link alone gives nothing; the one-time code ────────────────────────────────────────────────────────

it('gives no document data with the link alone and mails the code only to the stored address (8)', function () {
    createShare();
    $token = shareLinkToken();

    linkCall('documents', ['access_token' => $token])->assertNotFound()->assertJsonMissingPath('data');
    linkCall('code', ['token' => $token, 'email' => 'aanvaller@example.com'])->assertStatus(202)
        ->assertExactJson(['message' => 'Als deze link geldig is, is er een code verstuurd naar het e-mailadres waarmee is gedeeld.']);
    linkCall('code', ['token' => 'onbekende-link'])->assertStatus(202)
        ->assertExactJson(['message' => 'Als deze link geldig is, is er een code verstuurd naar het e-mailadres waarmee is gedeeld.']);

    $mail = shareCodeMails()->sole();
    expect($mail->hasTo('huisarts@example.com'))->toBeTrue()->and($mail->hasTo('aanvaller@example.com'))->toBeFalse();

    $code = lastShareCode();
    $share = PatientShare::query()->sole();
    expect($code)->toMatch('/^\d{6}$/')
        ->and($share->code_hash)->not->toBe($code)->not->toContain($code)
        ->and($share->code_expires_at->toIso8601String())->toBe('2027-01-04T09:10:00+00:00')
        ->and(json_encode(DB::table('patient_shares')->first()))->not->toContain($token);
});

it('refuses a wrong, used or expired code with the same message (8)', function () {
    createShare();
    $token = shareLinkToken();

    linkCall('code', ['token' => $token]);
    linkCall('verify', ['token' => $token, 'code' => '00000x'])->assertUnprocessable()->assertJsonValidationErrors(['code' => PatientShareService::INVALID_CODE]);
    $code = lastShareCode();
    linkCall('verify', ['token' => $token, 'code' => $code])->assertOk();
    linkCall('verify', ['token' => $token, 'code' => $code])->assertUnprocessable()->assertJsonValidationErrors(['code' => PatientShareService::INVALID_CODE]);

    linkCall('code', ['token' => $token]);
    $code = lastShareCode();
    $this->travel(11)->minutes();
    linkCall('verify', ['token' => $token, 'code' => $code])->assertUnprocessable()->assertJsonValidationErrors(['code' => PatientShareService::INVALID_CODE]);
});

it('invalidates the code after five wrong attempts (8)', function () {
    createShare();
    $token = shareLinkToken();
    linkCall('code', ['token' => $token]);
    $code = lastShareCode();
    $wrong = $code === '111111' ? '222222' : '111111';

    foreach (range(1, 5) as $ignored) {
        linkCall('verify', ['token' => $token, 'code' => $wrong])->assertUnprocessable();
    }

    linkCall('verify', ['token' => $token, 'code' => $code])->assertUnprocessable();
    expect(PatientShare::query()->sole()->code_hash)->toBeNull();

    // A new code works again.
    linkCall('code', ['token' => $token]);
    linkCall('verify', ['token' => $token, 'code' => lastShareCode()])->assertOk();
});

it('limits code requests per link per hour (8)', function () {
    createShare();
    $token = shareLinkToken();

    foreach (range(1, 5) as $ignored) {
        linkCall('code', ['token' => $token])->assertStatus(202);
    }

    linkCall('code', ['token' => $token])->assertStatus(429);
    linkCall('code', ['token' => 'onbekend'])->assertStatus(202);
    expect(shareCodeMails())->toHaveCount(5);

    $this->travel(61)->minutes();
    linkCall('code', ['token' => $token])->assertStatus(202);
});

it('needs the API key on the recipient routes', function () {
    $this->postJson('/api/share-links/code', ['token' => 'x'])->assertUnauthorized();
    $this->postJson('/api/share-links/verify', ['token' => 'x', 'code' => '123456'], ['Authorization' => 'Bearer p'])->assertUnauthorized();
});

// ─── Criterion 9: purpose encrypted; unreadable is reported, not erased ─────────────────────────────────────────────

it('stores the purpose encrypted and reports an unreadable one without overwriting it (9)', function () {
    $id = createShare();
    expect(DB::table('patient_shares')->value('purpose'))->not->toContain('Bespreken')->toStartWith('eyJpdiI6');

    $foreign = (new Encrypter(Encrypter::generateKey(config('app.cipher')), config('app.cipher')))->encryptString('Ander doel');
    DB::table('patient_shares')->update(['purpose' => $foreign]);

    shareCall('p', 'GET', "shares/{$id}")->assertJsonPath('data.purpose', null)->assertJsonPath('data.purpose_unreadable', true);
    shareCall('p', 'POST', "shares/{$id}/revoke")->assertOk()->assertJsonPath('data.purpose_unreadable', true);
    expect(DB::table('patient_shares')->value('purpose'))->toBe($foreign);
});

// ─── Criterion 10: end of the share ─────────────────────────────────────────────────────────────────────────────────

it('ends a chosen day at 23:59:59 Europe/Amsterdam, stored in UTC (10)', function () {
    createShare(['valid_until' => '2027-01-05']);

    expect(DB::table('patient_shares')->value('valid_until'))->toBe('2027-01-05 22:59:59');
    shareCall('p', 'GET', 'shares')->assertJsonPath('data.0.valid_until', '2027-01-05T23:59:59+01:00');
});

it('defaults to exactly 7×24 hours', function () {
    createShare();

    expect(DB::table('patient_shares')->value('valid_until'))->toBe('2027-01-11 09:00:00');
});

it('refuses an end in the past or beyond 7 days (10)', function (string $day, int $status) {
    shareCall('p', 'POST', 'shares', sharePayload(['valid_until' => $day]))->assertStatus($status);

    if ($status === 422) {
        shareCall('p', 'POST', 'shares', sharePayload(['valid_until' => $day]))->assertJsonValidationErrors('valid_until');
    }
})->with([
    'yesterday'           => ['2027-01-03', 422],
    'today'               => ['2027-01-04', 201],
    'last full day'       => ['2027-01-10', 201],
    'day 7 ends too late' => ['2027-01-11', 422],
    'not a date'          => ['11-01-2027', 422],
]);

// ─── Criterion 11: logs ─────────────────────────────────────────────────────────────────────────────────────────────

it('keeps tokens, code, recipient, purpose and titles out of the application and api log (11)', function () {
    config(['api-http-log.enabled' => true]);
    $logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged) {
        $logged[] = json_encode([$event->message, $event->context], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    });

    $id = createShare();
    $token = shareLinkToken();
    linkCall('code', ['token' => $token]);
    $code = lastShareCode();
    $access = linkCall('verify', ['token' => $token, 'code' => $code])->assertOk()->json('data.access_token');
    linkCall('documents', ['access_token' => $access])->assertOk();
    linkCall("documents/{$this->reportA->id}/download", ['access_token' => $access])->assertOk();
    shareCall('p', 'GET', 'shares')->assertOk();
    shareCall('p', 'GET', "shares/{$id}")->assertOk();
    shareCall('p', 'POST', "shares/{$id}/revoke")->assertOk();

    $all = implode("\n", $logged);
    expect(collect($logged)->filter(fn (string $line) => str_contains($line, 'api_http'))->count())->toBeGreaterThanOrEqual(8)
        ->and($all)->not->toContain($token)->not->toContain($access)->not->toContain('"'.$code.'"')
        ->not->toContain('huisarts@example.com')->not->toContain('Fictieve Huisarts')->not->toContain('Bespreken')
        ->not->toContain('MRI-verslag');
});
