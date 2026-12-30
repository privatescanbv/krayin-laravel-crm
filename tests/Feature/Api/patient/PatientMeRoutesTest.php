<?php

use App\Enums\PipelineStage;
use App\Models\Department;
use App\Models\DocumentType;
use App\Models\SalesLead;
use Database\Seeders\TestSeeder;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Webkul\Activity\Models\Activity;
use Webkul\Activity\Models\File as ActivityFile;
use Webkul\Contact\Models\Person;

/*
 * Ticket PatientPortaal 04: patient/me/* (bearer only) next to patient/{id}/* (bearer or API key), with the
 * patient put on the request by the patient.person middleware. Full middleware stack, no withoutMiddleware.
 */

beforeEach(function () {
    $this->seed(TestSeeder::class);
    config(['api.keys' => ['test-api-key']]);
    $this->apiKey = ['X-API-KEY' => 'test-api-key'];

    $this->patientA = Person::factory()->create(['keycloak_user_id' => 'kc-me-a']);
    $this->patientB = Person::factory()->create(['keycloak_user_id' => 'kc-me-b']);

    // Token "token-a" belongs to patient A, "token-b" to patient B, "token-unknown" to nobody; any other token is invalid.
    $provider = Mockery::mock();
    $provider->shouldReceive('userFromToken')->andReturnUsing(function (string $token) {
        $subject = ['token-a' => 'kc-me-a', 'token-b' => 'kc-me-b', 'token-unknown' => 'kc-me-unknown'][$token]
            ?? throw new RuntimeException('Invalid token');
        $user = new SocialiteUser;
        $user->setRaw(['sub' => $subject]);

        return $user->map(['id' => $subject]);
    });
    Socialite::shouldReceive('driver')->with('keycloak')->andReturn($provider);
});

function bearer(string $token): array
{
    return ['Authorization' => "Bearer {$token}"];
}

function meSale(Person $person): SalesLead
{
    $sale = SalesLead::factory()->create([
        'pipeline_stage_id' => PipelineStage::SALES_IN_BEHANDELING->id(),
        'department_id'     => Department::findPrivateScanId(),
    ]);
    $sale->persons()->attach($person->id);

    return $sale;
}

function meDocument(Person $person): ActivityFile
{
    Storage::fake('local');
    $activity = Activity::query()->create([
        'title'            => 'Uitslag',
        'type'             => 'file',
        'is_done'          => 1,
        'person_id'        => $person->id,
        'document_type_id' => DocumentType::factory()->create(['show_in_patient_portal' => true])->id,
    ]);
    $activity->portalPersons()->attach($person->id);
    $file = ActivityFile::query()->create(['name' => 'uitslag.pdf', 'path' => "activities/{$activity->id}/uitslag.pdf", 'activity_id' => $activity->id]);
    Storage::disk('local')->put($file->path, 'fictieve inhoud');

    return $file;
}

it('never lets the bearer of patient A reach the sales of B, and shows only the own sales on patient/me', function () {
    $saleA = meSale($this->patientA);
    $saleB = meSale($this->patientB);

    $this->getJson('/api/patient/kc-me-b/sales', bearer('token-a'))->assertForbidden()->assertJsonMissingPath('data');
    $this->getJson("/api/patient/kc-me-b/sales/{$saleB->id}", bearer('token-a'))->assertForbidden();
    $this->getJson("/api/patient/me/sales/{$saleB->id}", bearer('token-a'))->assertNotFound();

    $ids = collect($this->getJson('/api/patient/me/sales', bearer('token-a'))->assertOk()->json('data'))->pluck('id')->all();

    expect($ids)->toBe([(string) $saleA->id]);
});

it('answers 401 JSON to a valid API key on patient/me and never reads me as an id', function () {
    Person::factory()->create(['keycloak_user_id' => 'me']);

    $this->getJson('/api/patient/me/sales', $this->apiKey)->assertUnauthorized()->assertJsonPath('error', 'Unauthorized');
    $this->putJson('/api/patient/me/preferences', ['preferences' => ['sms_notifications_enabled' => true]], $this->apiKey)->assertUnauthorized();
    $this->getJson('/api/patient/me/documents/1/download', $this->apiKey)->assertUnauthorized();
});

it('counts a bearer next to an API key as bearer: 403 on patient/{id} of another patient, 401 on patient/me', function () {
    $headers = $this->apiKey + bearer('token-a');

    $this->getJson('/api/patient/kc-me-b/sales', $headers)->assertForbidden();
    $this->getJson('/api/patient/me/sales', $headers)->assertUnauthorized();
});

it('answers 404 for a token subject without a patient or user', function () {
    $this->getJson('/api/patient/me/sales', bearer('token-unknown'))->assertNotFound();
});

it('answers 401 without a token or with an invalid token on patient/me', function () {
    $this->getJson('/api/patient/me/sales')->assertUnauthorized();
    $this->getJson('/api/patient/me/sales', bearer('token-invalid'))->assertUnauthorized();
    $this->getJson('/api/patient/me/sales', ['Authorization' => 'Bearer '])->assertUnauthorized();
});

it('keeps the document download with only the API key on patient/{id}', function () {
    $file = meDocument($this->patientA);

    $this->get("/api/patient/kc-me-a/documents/{$file->id}/download", $this->apiKey)->assertOk();
    $this->getJson("/api/patient/kc-me-b/documents/{$file->id}/download", $this->apiKey)->assertNotFound();
});

it('downloads the own document with the bearer on patient/me, not a document of another patient', function () {
    $file = meDocument($this->patientA);

    $this->get("/api/patient/me/documents/{$file->id}/download", bearer('token-a'))->assertOk();
    $this->getJson("/api/patient/me/documents/{$file->id}/download", bearer('token-b'))->assertNotFound();
});

it('gives the same responses on patient/me as on patient/{id}', function (string $path) {
    meSale($this->patientA);
    meDocument($this->patientA);

    $viaId = $this->getJson("/api/patient/kc-me-a/{$path}", $this->apiKey)->assertOk()->json();
    $viaBearerId = $this->getJson("/api/patient/kc-me-a/{$path}", bearer('token-a'))->assertOk()->json();
    // Only the pagination links differ: they point to the route that was called.
    $viaMe = json_decode(str_replace('\/api\/patient\/me\/', '\/api\/patient\/kc-me-a\/', $this->getJson("/api/patient/me/{$path}", bearer('token-a'))->assertOk()->getContent()), true);

    expect($viaMe)->toBe($viaId)->and($viaBearerId)->toBe($viaId);
})->with(['sales', 'documents', 'dashboard', 'counters', 'preferences', 'messages', 'details', 'notifications', 'actions', 'forms']);

it('limits per patient: after 120 calls patient A gets 429 and patient B still 200', function () {
    foreach (range(1, 120) as $i) {
        $this->getJson('/api/patient/kc-me-a/message-categories', $this->apiKey)->assertOk();
    }

    $this->getJson('/api/patient/kc-me-a/message-categories', $this->apiKey)->assertTooManyRequests();
    $this->getJson('/api/patient/kc-me-b/message-categories', $this->apiKey)->assertOk();
});

it('counts patient/me per patient, in the same bucket as patient/{id}', function () {
    foreach (range(1, 120) as $i) {
        $this->getJson('/api/patient/kc-me-a/message-categories', $this->apiKey)->assertOk();
    }

    $this->getJson('/api/patient/me/message-categories', bearer('token-a'))->assertTooManyRequests();
    $this->getJson('/api/patient/me/message-categories', bearer('token-b'))->assertOk();
});

it('limits a bearer per patient, not per IP: A gets 429 from patient.throttle after 120 calls, B from the same IP still 200', function () {
    foreach (range(1, 60) as $i) {
        $this->getJson('/api/patient/me/message-categories', bearer('token-a'))->assertOk();
        $this->getJson('/api/patient/kc-me-a/message-categories', bearer('token-a'))->assertOk();
    }

    $this->getJson('/api/patient/me/message-categories', bearer('token-a'))->assertTooManyRequests();
    $this->getJson('/api/patient/kc-me-a/message-categories', bearer('token-a'))->assertTooManyRequests();
    $this->getJson('/api/patient/me/message-categories', bearer('token-b'))->assertOk();
    $this->getJson('/api/patient/kc-me-b/message-categories', bearer('token-b'))->assertOk();
});

it('keeps 60 per IP for a bearer outside api/patient', function () {
    foreach (range(1, 60) as $i) {
        $this->getJson('/api/keycloak/persons/kc-me-a', bearer('token-invalid'))->assertUnauthorized();
    }

    $this->getJson('/api/keycloak/persons/kc-me-a', bearer('token-invalid'))->assertTooManyRequests();
});

it('keeps 60 per IP for a call on api/patient without authentication', function () {
    foreach (range(1, 60) as $i) {
        $this->getJson('/api/patient/me/sales')->assertUnauthorized();
    }

    $this->getJson('/api/patient/me/sales')->assertTooManyRequests();
    $this->getJson('/api/patient/me/sales', bearer('token-a'))->assertOk();
});

it('registers every patient/{id} route under patient/me except the password reset, with its own name', function () {
    $routes = collect(Route::getRoutes()->getRoutes());
    $signature = fn ($route, string $prefix) => implode('|', $route->methods()).' '.substr($route->uri(), strlen($prefix));

    $idRoutes = $routes->filter(fn ($route) => str_starts_with($route->uri(), 'api/patient/{id}/'))
        ->map(fn ($route) => $signature($route, 'api/patient/{id}/'))->sort()->values()->all();
    // Mandates, the address book, access (history) and shares exist only on patient/me: never with the API key (tickets PatientPortaal 23-26).
    $meRoutes = $routes->filter(fn ($route) => str_starts_with($route->uri(), 'api/patient/me/')
        && ! preg_match('#^api/patient/me/(mandates|mandate-invitations|address-book|access|access-history|shares)(/|$)#', $route->uri()));

    expect($meRoutes->map(fn ($route) => $signature($route, 'api/patient/me/'))->sort()->values()->all())
        ->toBe(array_values(array_diff($idRoutes, ['POST password/reset'])))
        ->and($meRoutes->every(fn ($route) => str_starts_with((string) $route->getName(), 'api.patient.me.')))->toBeTrue()
        // patient.bearer (login address, ticket PatientPortaal 30) may follow: those routes refuse the API key.
        ->and($meRoutes->every(fn ($route) => array_slice(array_values(array_diff($route->gatherMiddleware(), ['patient.bearer'])), -2) === ['patient.person', 'patient.throttle']))->toBeTrue();
});

it('caches the routes', function () {
    expect(Artisan::call('route:cache'))->toBe(0);
})->after(fn () => Artisan::call('route:clear'));

it('writes no token or API key to the log', function () {
    $logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged) {
        $logged[] = $event->message.json_encode($event->context);
    });

    $this->getJson('/api/patient/me/sales', bearer('token-a'))->assertOk();
    $this->getJson('/api/patient/me/sales', bearer('token-invalid'))->assertUnauthorized();
    $this->getJson('/api/patient/me/sales', $this->apiKey)->assertUnauthorized();
    $this->getJson('/api/patient/kc-me-a/sales', $this->apiKey)->assertOk();

    expect($logged)->not->toBeEmpty()
        ->and(implode("\n", $logged))->not->toContain('token-a')->not->toContain('token-invalid')->not->toContain('test-api-key');
});
