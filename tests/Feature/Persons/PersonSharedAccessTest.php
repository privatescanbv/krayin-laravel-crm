<?php

use App\Enums\ActivityType;
use App\Enums\PipelineStage;
use App\Http\Controllers\Admin\Contacts\PersonSharedAccessController;
use App\Mail\TwoFactorCodeMail;
use App\Models\Department;
use App\Models\PatientMandate;
use App\Models\PatientShare;
use App\Models\SalesLead;
use Carbon\CarbonImmutable;
use Database\Seeders\TestSeeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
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
 * Ticket #795: "Gedeelde toegang" on the person page. P is the patient with sales S and S2, D and E delegates of P,
 * Q another patient. Full middleware stack, Socialite mocked for the portal calls; fictitious data. "Now" is
 * 2027-01-04 10:00 Europe/Amsterdam (09:00 UTC).
 */

beforeEach(function () {
    test()->withoutMiddleware(CanInstall::class);
    test()->withoutVite();
    $this->seed(TestSeeder::class);
    config(['api.keys' => ['test-api-key']]);
    Mail::fake();
    $this->travelTo(CarbonImmutable::parse('2027-01-04 09:00:00', 'UTC'));

    $provider = Mockery::mock();
    $provider->shouldReceive('userFromToken')->andReturnUsing(function (string $token) {
        $user = new SocialiteUser;
        $user->setRaw(['sub' => "kc-{$token}"]);

        return $user->map(['id' => "kc-{$token}", 'email' => "{$token}@example.com"]);
    });
    Socialite::shouldReceive('driver')->with('keycloak')->andReturn($provider);

    $this->admin = getDefaultAdmin();
    $this->actingAs($this->admin, 'user');

    $this->patient = Person::factory()->create(['keycloak_user_id' => 'kc-p']);
    $this->delegate = Person::factory()->create(['keycloak_user_id' => 'kc-d']);
    $this->delegateTwo = Person::factory()->create(['keycloak_user_id' => 'kc-e']);
    $this->other = Person::factory()->create(['keycloak_user_id' => 'kc-q']);
    $this->sale = saSale($this->patient, 'Fictieve sale knie');
    $this->secondSale = saSale($this->patient, 'Fictieve sale rug');
});

function saSale(Person $person, string $name = 'Fictieve sale', ?int $departmentId = null): SalesLead
{
    $sale = SalesLead::factory()->create([
        'name'              => $name,
        'pipeline_stage_id' => PipelineStage::SALES_IN_BEHANDELING->id(),
        'department_id'     => $departmentId ?? Department::findPrivateScanId(),
    ]);
    $sale->persons()->attach($person->id);

    return $sale;
}

function saMandate(array $attributes = [], ?Person $recipient = null): PatientMandate
{
    $factory = PatientMandate::factory();
    $factory = $recipient !== null ? $factory->active($recipient) : $factory;

    return $factory->create($attributes + [
        'person_id'       => test()->patient->id,
        'sales_lead_id'   => test()->sale->id,
        'recipient_email' => $recipient !== null ? "{$recipient->keycloak_user_id}@example.com" : 'uitgenodigd@example.com',
    ]);
}

/**
 * A share with one file per name; `$access` is an access token of a recipient who is already in with a code.
 */
function saShare(array $attributes = [], array $fileNames = ['verslag-knie-fictief.pdf'], ?string $access = null, ?string $link = null): PatientShare
{
    $share = PatientShare::factory()->create($attributes + [
        'person_id'         => test()->patient->id,
        'recipient_name'    => 'Fictieve Huisarts',
        'recipient_email'   => 'huisarts@example.com',
        'valid_until'       => CarbonImmutable::parse('2027-01-05 22:59:59', 'UTC'),
        'token_hash'        => hash('sha256', $link ?? Str::random(40)),
        'access_token_hash' => $access !== null ? hash('sha256', $access) : null,
        'access_expires_at' => $access !== null ? now()->addMinutes(30) : null,
    ]);

    foreach ($fileNames as $name) {
        $activity = Activity::query()->create(['title' => 'Verslag', 'type' => 'file', 'is_done' => 1, 'sales_lead_id' => test()->sale->id]);
        $file = ActivityFile::query()->create(['name' => $name, 'path' => "activities/{$activity->id}/{$name}", 'activity_id' => $activity->id]);
        $share->documents()->create(['activity_file_id' => $file->id, 'activity_id' => $activity->id, 'sales_lead_id' => test()->sale->id]);
    }

    return $share;
}

function saPage(?Person $person = null): TestResponse
{
    return test()->get(route('admin.contacts.persons.view', ($person ?? test()->patient)->id))->assertOk();
}

function saPost(string $route, int|string $id, ?Person $person = null): TestResponse
{
    return test()->post(route("admin.contacts.persons.shared_access.{$route}", [($person ?? test()->patient)->id, $id]));
}

/**
 * The system activities on the logbook of the patient about mandates and shares.
 *
 * @return Collection<int, Activity>
 */
function saLog(): Collection
{
    return Activity::query()->where('type', ActivityType::SYSTEM->value)->where('person_id', test()->patient->id)->orderBy('id')->get();
}

function saViewOnlyEmployee(): User
{
    $role = Role::create([
        'name'            => 'Fictieve medewerker zonder bewerken',
        'permission_type' => 'custom',
        'permissions'     => ['contacts', 'contacts.persons', 'contacts.persons.view'],
    ]);

    return makeUser(['role_id' => $role->id, 'view_permission' => 'global']);
}

// ── 1 and 2: menu item, own screen and counter ─────────────────────────────────

it('shows Gedeelde toegang as the last menu item with a grey count, an own screen and a direct link', function () {
    saMandate([], $this->delegate);
    saMandate();

    $html = saPage()->getContent();
    $nav = Str::betweenFirst($html, '<!-- Vertical Navigation Menu -->', '</nav>');

    // Last item, below Sales.
    expect(Str::afterLast($nav, '@click="setSection('))->toStartWith("'gedeelde-toegang')")
        ->and(strpos($nav, 'Sales'))->toBeLessThan(strpos($nav, 'Gedeelde toegang'))
        ->and($nav)->toContain('data-shared-access-count="2"')
        ->and(Str::betweenFirst($nav, 'data-menu-item="gedeelde-toegang"', '</button>'))->toContain('bg-gray-100')->toContain('text-gray-600')
        ->not->toContain('bg-red')->not->toContain('text-red');

    // Own section and reachable through #gedeelde-toegang; nothing added to Algemeen.
    expect($html)->toContain("leadDetailSection === 'gedeelde-toegang'")
        ->and($html)->toMatch("/validSections = \\[[^\\]]*'gedeelde-toegang'\\]/")
        ->and(Str::betweenFirst($html, "leadDetailSection === 'algemeen'", "leadDetailSection === 'patient-berichten'"))->not->toContain('Gedeelde toegang');
});

it('keeps the menu item without a number when nothing is shared, and shows the empty message', function () {
    saMandate(['revoked_at' => now()->subDay()], $this->delegate);

    saPage()->assertSee('data-menu-item="gedeelde-toegang"', false)
        ->assertDontSee('data-shared-access-count', false)
        ->assertSee('Niemand heeft nu toegang via een machtiging of gedeelde link.')
        ->assertDontSee('data-shared-access-part', false);
});

it('does not show the item on leads, sales and orders', function () {
    // The menu only shows it with the prop the person page sets; lead, sale and order pages do not set it.
    $this->blade('<x-adminc::components.entity-navigation-menu :activitiesCount="0" :showSales="true" />')
        ->assertDontSee('Gedeelde toegang');

    foreach (['packages/Webkul/Admin/src/Resources/views/leads/view.blade.php', 'resources/views/adminc/sales_leads/view.blade.php', 'packages/Webkul/Admin/src/Resources/views/orders/view.blade.php'] as $view) {
        expect(file_get_contents(base_path($view)))->not->toContain('showSharedAccess');
    }

    $this->get(route('admin.sales-leads.view', $this->sale->id))->assertOk()->assertDontSee('Gedeelde toegang');
});

// ── 3: exactly what gives access now ───────────────────────────────────────────

it('shows only open and active rows of this person, with the right details and no purpose, link or token', function () {
    $pending = saMandate(['recipient_name' => 'Fictieve Uitgenodigde']);
    $active = saMandate(['recipient_name' => 'Fictieve Partner', 'permissions' => ['dossier', 'documents', 'messages', 'financial'], 'can_act' => true], $this->delegate);
    $withEnd = saMandate(['recipient_name' => 'Fictieve Zus', 'sales_lead_id' => $this->secondSale->id, 'permissions' => ['documents'],
        'valid_until'                      => CarbonImmutable::parse('2027-01-05 22:59:59', 'UTC')], $this->delegateTwo);
    saMandate(['recipient_name' => 'Verlopen Machtiging', 'valid_until' => now()->subMinute()], $this->delegate);
    saMandate(['recipient_name' => 'Verlopen Uitnodiging', 'invitation_expires_at' => now()->subMinute(), 'recipient_email' => 'v@example.com']);
    saMandate(['recipient_name' => 'Afgewezen Uitnodiging', 'declined_at' => now()->subDay(), 'recipient_email' => 'a@example.com']);
    saMandate(['recipient_name' => 'Geannuleerde Uitnodiging', 'cancelled_at' => now()->subDay(), 'recipient_email' => 'g@example.com']);
    saMandate(['recipient_name' => 'Ingetrokken Machtiging', 'revoked_at' => now()->subDay()], $this->delegate);

    $otherSale = saSale($this->other, 'Fictieve sale van Q');
    $received = saMandate(['person_id' => $this->other->id, 'sales_lead_id' => $otherSale->id], $this->patient);
    saMandate(['person_id' => $this->other->id, 'sales_lead_id' => $otherSale->id, 'revoked_at' => now()->subDay(), 'recipient_name' => 'Ingetrokken Ontvangen'], $this->patient);
    saMandate(['person_id' => $this->other->id, 'sales_lead_id' => $otherSale->id, 'recipient_name' => 'Machtiging Van Q'], $this->delegate);

    $share = saShare(['actions' => [PatientShare::ACTION_VIEW]], ['mri-knie-fictief.pdf', 'rapport-rug-fictief.pdf']);
    saShare(['recipient_name' => 'Verlopen Link', 'valid_until' => now()->subMinute()]);
    saShare(['recipient_name' => 'Ingetrokken Link', 'revoked_at' => now()->subDay()]);
    saShare(['recipient_name' => 'Link Van Q', 'person_id' => $this->other->id]);

    $response = saPage()->assertSee('data-shared-access-count="5"', false);
    $html = $response->getContent();

    foreach (['Verlopen Machtiging', 'Verlopen Uitnodiging', 'Afgewezen Uitnodiging', 'Geannuleerde Uitnodiging', 'Ingetrokken Machtiging', 'Ingetrokken Ontvangen', 'Machtiging Van Q', 'Verlopen Link', 'Ingetrokken Link', 'Link Van Q', 'Niemand heeft nu toegang'] as $hidden) {
        expect($html)->not->toContain($hidden);
    }

    $row = fn (string $key) => Str::betweenFirst($html, "data-shared-access-row=\"{$key}\"", 'data-shared-access-row=');

    expect(substr_count($html, 'data-shared-access-row="'))->toBe(5)
        ->and($row("mandate-{$pending->id}"))->toContain('Fictieve Uitgenodigde')->toContain('Status: In afwachting')->toContain('Fictieve sale knie')->not->toContain('Einddatum')
        ->and($row("mandate-{$active->id}"))->toContain('Rechten: Dossier, Documenten, Berichten, Financieel, mag handelen')->toContain('Status: Actief')
        ->toContain(route('admin.sales-leads.view', $this->sale->id))
        ->and($row("mandate-{$withEnd->id}"))->toContain('Rechten: Documenten')->toContain('Einddatum: 05-01-2027 23:59')->toContain('Fictieve sale rug')
        ->and($row("received-{$received->id}"))->toContain(route('admin.contacts.persons.view', $this->other->id))->toContain(e($this->other->name))
        ->toContain('Fictieve sale van Q')->not->toContain('<v-shared-access-end-button')
        ->and($row("share-{$share->id}"))->toContain('Fictieve Huisarts')->toContain('huisarts@example.com')
        ->toContain('mri-knie-fictief.pdf, rapport-rug-fictief.pdf')->toContain('Bekijken')->not->toContain('Downloaden')
        ->toContain('Geldig tot: 05-01-2027 23:59');

    // Gegeven machtigingen never show the address of the recipient; no purpose, link, token or code at all.
    expect($html)->not->toContain('d@example.com')->not->toContain('uitgenodigd@example.com')
        ->not->toContain('Meekijken')->not->toContain('Second opinion')->not->toContain('token=')
        ->not->toContain($share->token_hash)->not->toContain($pending->token_hash);

    // Text from the portal is never compiled by Vue.
    expect(substr_count($html, ' v-pre>'))->toBeGreaterThanOrEqual(5);
});

// ── 4 and 5: ending access ─────────────────────────────────────────────────────

it('revokes a mandate at once, keeps the other one working and logs it with the staff member', function () {
    $mandate = saMandate([], $this->delegate);
    $kept = saMandate(['sales_lead_id' => $this->secondSale->id], $this->delegateTwo);
    $context = fn (PatientMandate $m, string $as, SalesLead $sale) => test()->json('GET', "/api/patient/me/mandates/{$m->id}/sales/{$sale->id}/context", [], ['Authorization' => "Bearer {$as}"]);

    $context($mandate, 'd', $this->sale)->assertOk();
    $logBefore = saLog()->count();

    saPage()->assertSee('data-shared-access-count="2"', false)
        ->assertSee(route('admin.contacts.persons.shared_access.mandates.revoke', [$this->patient->id, $mandate->id]), false)
        ->assertSee(PersonSharedAccessController::CONFIRMATION);

    saPost('mandates.revoke', $mandate->id)
        ->assertRedirect(route('admin.contacts.persons.view', $this->patient->id).'#gedeelde-toegang')
        ->assertSessionHas('success', 'De machtiging is ingetrokken.');

    expect($mandate->fresh()->revoked_at)->not->toBeNull();
    $context($mandate, 'd', $this->sale)->assertNotFound();
    $context($kept, 'e', $this->secondSale)->assertOk();

    saPage()->assertSee('data-shared-access-count="1"', false)->assertDontSee("data-shared-access-row=\"mandate-{$mandate->id}\"", false);

    // Exactly one record, with the name of the staff member in the logbook.
    $log = saLog()->slice($logBefore)->values();
    expect($log)->toHaveCount(1)
        ->and($log[0]->user_id)->toBe($this->admin->id)
        ->and($log[0]->title)->toBe("Machtiging {$mandate->recipient_name}: ingetrokken")
        ->and($log[0]->additional['actor'])->toBe(['type' => 'staff', 'user_id' => $this->admin->id, 'name' => $this->admin->name]);

    $this->getJson(route('admin.contacts.persons.activities.index', $this->patient->id))->assertOk()
        ->assertJsonFragment(['title' => "Machtiging {$mandate->recipient_name}: ingetrokken", 'user_id' => $this->admin->id]);

    // Repeating changes and logs nothing.
    saPost('mandates.revoke', $mandate->id)->assertRedirect();
    expect(saLog()->count())->toBe($logBefore + 1);
});

it('cancels an open invitation, so accepting it gives a 404', function () {
    $invitation = saMandate(['recipient_email' => 'd@example.com', 'token_hash' => hash('sha256', 'fictieve-uitnodiging')]);

    saPage()->assertSee(route('admin.contacts.persons.shared_access.mandates.cancel', [$this->patient->id, $invitation->id]), false)
        ->assertDontSee(route('admin.contacts.persons.shared_access.mandates.revoke', [$this->patient->id, $invitation->id]), false);

    saPost('mandates.cancel', $invitation->id)
        ->assertRedirect(route('admin.contacts.persons.view', $this->patient->id).'#gedeelde-toegang')
        ->assertSessionHas('success', 'De uitnodiging is geannuleerd.');

    expect($invitation->fresh()->cancelled_at)->not->toBeNull()
        ->and(saLog()->last()->additional)->toMatchArray(['event' => 'invitation', 'outcome' => 'cancelled']);

    $this->json('POST', '/api/patient/me/mandate-invitations/accept', ['token' => 'fictieve-uitnodiging'], ['Authorization' => 'Bearer d'])->assertNotFound();
    saPage()->assertSee('Niemand heeft nu toegang via een machtiging of gedeelde link.');
});

it('shows a message on the same screen when the invitation was accepted in the meantime', function () {
    $invitation = saMandate([], $this->delegate);
    $logBefore = saLog()->count();

    saPost('mandates.cancel', $invitation->id)
        ->assertRedirect(route('admin.contacts.persons.view', $this->patient->id).'#gedeelde-toegang')
        ->assertSessionHas('error', 'Deze uitnodiging staat niet meer open.');

    expect($invitation->fresh()->cancelled_at)->toBeNull()->and(saLog()->count())->toBe($logBefore);
});

it('revokes a share at once, also for a recipient already in, and keeps the other share working', function () {
    $share = saShare([], ['verslag-a-fictief.pdf'], access: 'toegang-a', link: 'link-a');
    $kept = saShare(['recipient_name' => 'Fictieve Specialist', 'recipient_email' => 'specialist@example.com'], ['verslag-b-fictief.pdf'], access: 'toegang-b');
    $documents = fn (string $access) => test()->postJson('/api/share-links/documents', ['access_token' => $access], ['X-API-KEY' => 'test-api-key']);

    $documents('toegang-a')->assertOk();

    saPost('shares.revoke', $share->id)
        ->assertRedirect(route('admin.contacts.persons.view', $this->patient->id).'#gedeelde-toegang')
        ->assertSessionHas('success', 'De gedeelde link is ingetrokken.');

    $documents('toegang-a')->assertNotFound();
    $documents('toegang-b')->assertOk();

    // A new code for the link gives nothing.
    $this->postJson('/api/share-links/code', ['token' => 'link-a'], ['X-API-KEY' => 'test-api-key'])->assertStatus(202);
    Mail::assertNotSent(TwoFactorCodeMail::class);
    expect($share->fresh()->code_hash)->toBeNull();

    $log = saLog()->last();
    expect($log->user_id)->toBe($this->admin->id)
        ->and($log->title)->toBe('Gedeeld met Fictieve Huisarts: ingetrokken')
        ->and($log->additional['actor']['type'])->toBe('staff')
        ->and($kept->fresh()->revoked_at)->toBeNull();

    saPage()->assertSee('data-shared-access-count="1"', false);
});

it('shows the staff member without name in the access history of the portal', function (?int $departmentId, string $label) {
    if ($departmentId !== null) {
        SalesLead::query()->whereKey([$this->sale->id, $this->secondSale->id])->update(['department_id' => $departmentId]);
    }

    $mandate = saMandate([], $this->delegate);
    $share = saShare();
    saPost('mandates.revoke', $mandate->id);
    saPost('shares.revoke', $share->id);

    $events = collect($this->json('GET', '/api/patient/me/access-history?per_page=100', [], ['Authorization' => 'Bearer p'])->assertOk()->json('data'))
        ->whereIn('action', ['mandate_revoked', 'share_revoked']);

    expect($events)->toHaveCount(2);

    foreach ($events as $event) {
        expect($event['actor'])->toBe(['category' => 'staff', 'label' => $label])
            ->and(json_encode($event))->not->toContain($this->admin->name);
    }
})->with([
    'Privatescan' => [null, 'Medewerker Privatescan'],
    'Herniapoli'  => [fn () => Department::findHerniaId(), 'Medewerker Herniapoli'],
]);

// ── 6: rights and 404 ──────────────────────────────────────────────────────────

it('refuses ending without edit rights on persons: no buttons, 403 and nothing changed', function () {
    $mandate = saMandate([], $this->delegate);
    $invitation = saMandate();
    $share = saShare();
    $logBefore = saLog()->count();

    $this->actingAs(saViewOnlyEmployee(), 'user');

    saPage()->assertSee("data-shared-access-row=\"mandate-{$mandate->id}\"", false)
        ->assertDontSee('<v-shared-access-end-button', false);

    saPost('mandates.revoke', $mandate->id)->assertForbidden();
    saPost('mandates.cancel', $invitation->id)->assertForbidden();
    saPost('shares.revoke', $share->id)->assertForbidden();

    expect($mandate->fresh()->revoked_at)->toBeNull()
        ->and($invitation->fresh()->cancelled_at)->toBeNull()
        ->and($share->fresh()->revoked_at)->toBeNull()
        ->and(saLog()->count())->toBe($logBefore);
});

it('gives a 404 for a mandate or share of someone else, a received mandate and an id that is not a number', function () {
    $otherSale = saSale($this->other);
    $ofOther = saMandate(['person_id' => $this->other->id, 'sales_lead_id' => $otherSale->id], $this->delegate);
    $invitationOfOther = saMandate(['person_id' => $this->other->id, 'sales_lead_id' => $otherSale->id]);
    $received = saMandate(['person_id' => $this->other->id, 'sales_lead_id' => $otherSale->id], $this->patient);
    $shareOfOther = saShare(['person_id' => $this->other->id]);
    $systemActivities = fn () => Activity::query()->where('type', ActivityType::SYSTEM->value)->count();
    $before = $systemActivities();

    saPost('mandates.revoke', $ofOther->id)->assertNotFound();
    saPost('mandates.cancel', $invitationOfOther->id)->assertNotFound();
    saPost('mandates.revoke', $received->id)->assertNotFound();
    saPost('shares.revoke', $shareOfOther->id)->assertNotFound();
    saPost('mandates.revoke', 'abc')->assertNotFound();
    saPost('shares.revoke', '1x')->assertNotFound();
    $this->post("/admin/contacts/persons/abc/shared-access/shares/{$shareOfOther->id}/revoke")->assertNotFound();

    expect($ofOther->fresh()->revoked_at)->toBeNull()
        ->and($invitationOfOther->fresh()->cancelled_at)->toBeNull()
        ->and($received->fresh()->revoked_at)->toBeNull()
        ->and($shareOfOther->fresh()->revoked_at)->toBeNull()
        ->and($systemActivities())->toBe($before);
});

// ── 8, 9 and 10: unreadable purpose, no sensitive data, fixed queries ──────────

it('loads and revokes with an unreadable purpose, and leaves the raw purpose as it was', function () {
    $mandate = saMandate([], $this->delegate);
    $share = saShare();
    DB::table('patient_mandates')->where('id', $mandate->id)->update(['purpose' => 'eyJpdiI6Im9ubGVlc2JhYXIifQ==']);
    DB::table('patient_shares')->where('id', $share->id)->update(['purpose' => 'eyJpdiI6Im9ubGVlc2JhYXIifQ==']);

    saPage()->assertSee("data-shared-access-row=\"mandate-{$mandate->id}\"", false);

    saPost('mandates.revoke', $mandate->id)->assertSessionHas('success');
    saPost('shares.revoke', $share->id)->assertSessionHas('success');

    expect(DB::table('patient_mandates')->where('id', $mandate->id)->value('purpose'))->toBe('eyJpdiI6Im9ubGVlc2JhYXIifQ==')
        ->and(DB::table('patient_shares')->where('id', $share->id)->value('purpose'))->toBe('eyJpdiI6Im9ubGVlc2JhYXIifQ==')
        ->and($mandate->fresh()->revoked_at)->not->toBeNull()
        ->and($share->fresh()->revoked_at)->not->toBeNull();
});

it('puts no address, purpose, token or code in the message, the logbook title or additional', function () {
    $mandate = saMandate(['purpose' => 'Geheim fictief doel'], $this->delegate);
    $invitation = saMandate(['purpose' => 'Geheim fictief doel', 'recipient_email' => 'uitnodiging@example.com']);
    $share = saShare(['purpose' => 'Geheim fictief doel', 'code_hash' => 'fictieve-codehash'], access: 'toegang-geheim', link: 'link-geheim');
    $logBefore = saLog()->count();

    $messages = [
        saPost('mandates.revoke', $mandate->id)->baseResponse->getSession()->get('success'),
        saPost('mandates.cancel', $invitation->id)->baseResponse->getSession()->get('success'),
        saPost('shares.revoke', $share->id)->baseResponse->getSession()->get('success'),
    ];
    $records = saLog()->slice($logBefore)->map(fn (Activity $row) => $row->title.json_encode($row->additional))->implode(' ');

    expect($records)->not->toBeEmpty();

    foreach ([...$messages, $records] as $text) {
        expect($text)->not->toContain('@example.com')->not->toContain('Geheim fictief doel')
            ->not->toContain('toegang-geheim')->not->toContain('link-geheim')->not->toContain('fictieve-codehash')
            ->not->toContain($mandate->token_hash)->not->toContain($share->token_hash);
    }
});

it('uses as many queries for 20 rows as for 2', function () {
    $queriesFor = function () {
        DB::flushQueryLog();
        DB::enableQueryLog();
        saPage();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    saMandate([], $this->delegate);
    saShare();
    // The first request warms caches (settings, roles) that are not part of this screen.
    saPage();
    $few = $queriesFor();

    foreach (range(1, 9) as $index) {
        saMandate(['sales_lead_id' => saSale($this->patient, "Fictieve sale {$index}")->id, 'recipient_email' => "extra{$index}@example.com"]);
        saShare(['recipient_email' => "ontvanger{$index}@example.com"], ["verslag-{$index}.pdf", "bijlage-{$index}.pdf"]);
    }

    saPage()->assertSee('data-shared-access-count="20"', false);

    expect($queriesFor())->toBe($few);
});
