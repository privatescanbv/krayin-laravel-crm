<?php

use App\Enums\PipelineStage;
use App\Enums\RoleCode;
use App\Models\Department;
use App\Models\DocumentType;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PatientMessageCategory;
use App\Models\ProductType;
use App\Models\SalesLead;
use App\Services\PatientPortal\PatientSaleAccess;
use App\Services\PatientPortal\PatientSaleContextService;
use Database\Seeders\TestSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Webkul\Activity\Models\Activity;
use Webkul\Activity\Models\File as ActivityFile;
use Webkul\Contact\Models\Person;
use Webkul\Lead\Models\Lead;
use Webkul\Product\Models\Product;
use Webkul\User\Models\Role;
use Webkul\User\Models\User;

/*
 * Ticket PatientPortaal 22: GET sales/{saleId}/context, the context of one sale (dossier) with effective access,
 * modules and actions. Full middleware stack, Socialite mocked; fictitious data only.
 */

beforeEach(function () {
    $this->seed(TestSeeder::class);
    config(['api.keys' => ['test-api-key']]);
    $this->apiKey = ['X-API-KEY' => 'test-api-key'];

    $this->patientP = Person::factory()->create(['keycloak_user_id' => 'kc-ctx-p']);
    $this->patientQ = Person::factory()->create(['keycloak_user_id' => 'kc-ctx-q']);

    // "token-p" is patient P, "token-q" patient Q, "token-clinic" a clinic account; "token-expired" and any other token are refused.
    $provider = Mockery::mock();
    $provider->shouldReceive('userFromToken')->andReturnUsing(function (string $token) {
        $subject = ['token-p' => 'kc-ctx-p', 'token-q' => 'kc-ctx-q', 'token-clinic' => 'kc-ctx-clinic'][$token]
            ?? throw new RuntimeException($token === 'token-expired' ? 'Token expired' : 'Invalid token');
        $user = new SocialiteUser;
        $user->setRaw(['sub' => $subject]);

        return $user->map(['id' => $subject]);
    });
    Socialite::shouldReceive('driver')->with('keycloak')->andReturn($provider);
});

function ctxBearer(string $token): array
{
    return ['Authorization' => "Bearer {$token}"];
}

function ctxSale(Person $person, PipelineStage $stage, ?int $departmentId, array $attributes = []): SalesLead
{
    $sale = SalesLead::factory()->create($attributes + [
        'name'              => 'Fictieve Patiënt',
        'pipeline_stage_id' => $stage->id(),
        'department_id'     => $departmentId,
    ]);
    $sale->persons()->attach($person->id);

    return $sale;
}

/**
 * An order of $sale with one line of product type $typeName; future puts the first examination in two days.
 */
function ctxOrder(SalesLead $sale, string $typeName = 'Total Bodyscan', bool $future = true): Order
{
    $order = Order::factory()->create([
        'sales_lead_id'        => $sale->id,
        'pipeline_stage_id'    => PipelineStage::ORDER_WACHTEN_UITVOERING->id(),
        'first_examination_at' => $future ? now()->addDays(2) : null,
    ]);
    $type = ProductType::firstOrCreate(['name' => $typeName]);
    OrderItem::factory()->create(['order_id' => $order->id, 'product_id' => Product::factory()->create(['product_type_id' => $type->id])->id, 'name' => $typeName]);

    return $order;
}

function ctxGet(string $url, array $headers): TestResponse
{
    return test()->getJson($url, $headers);
}

/**
 * Module ids of a context response.
 *
 * @return list<string>
 */
function ctxModuleIds(TestResponse $response): array
{
    return array_column($response->json('data.modules'), 'id');
}

/**
 * An error response carries no object data: only message (and the error code of the 401).
 */
function ctxExpectNoObjectData(TestResponse $response): void
{
    expect(array_diff(array_keys($response->json()), ['message', 'error']))->toBe([]);

    foreach (['"sale"', '"department"', '"type"', '"modules"', '"actions"', '"scopes"', '"access"', '"counts"', 'Total Bodyscan'] as $needle) {
        $response->assertDontSee($needle, false);
    }
}

const CTX_PRIVATESCAN_MODULES = ['timeline', 'appointments', 'documents', 'messages', 'forms', 'payments', 'results', 'info_cards'];
const CTX_HERNIAPOLI_MODULES = ['timeline', 'appointments', 'documents', 'messages', 'forms', 'payments', 'results', 'insurance', 'aftercare', 'info_cards'];
const CTX_BASE_MODULES = ['timeline', 'appointments', 'documents', 'messages', 'info_cards'];

it('gives the context of an own active Privatescan sale with the bearer on patient/me (criterion 1)', function () {
    $sale = ctxSale($this->patientP, PipelineStage::SALES_IN_BEHANDELING, Department::findPrivateScanId());
    ctxOrder($sale);
    $id = $sale->id;

    $response = ctxGet("/api/patient/me/sales/{$id}/context", ctxBearer('token-p'))->assertOk();
    $detail = ctxGet("/api/patient/me/sales/{$id}", ctxBearer('token-p'))->assertOk()->json('data');

    expect(array_keys($response->json('data')))->toBe([
        'sale', 'department', 'type', 'status', 'is_closed', 'started_at', 'closed_at', 'access', 'modules', 'actions', 'source',
    ])
        ->and($response->json('data.sale'))->toBe(['id' => (string) $id, 'label' => 'Total Bodyscan'])
        ->and($response->json('data.department'))->toBe(['id' => 'privatescan', 'label' => 'Privatescan'])
        ->and($response->json('data.type.label'))->toBe('Total Bodyscan')
        ->and($response->json('data.status'))->toBe(['id' => 'scheduled', 'label' => 'Ingepland'])
        ->and($response->json('data.is_closed'))->toBeFalse()
        ->and(Arr::only($response->json('data'), ['department', 'type', 'status', 'is_closed', 'started_at', 'closed_at']))
        ->toBe(Arr::only($detail, ['department', 'type', 'status', 'is_closed', 'started_at', 'closed_at']))
        ->and($response->json('data.sale.label'))->toBe($detail['label'])
        ->and($response->json('data.access'))->toBe(['relation' => 'self', 'scopes' => ['dossier', 'documents', 'messages', 'financial']])
        ->and($response->json('data.modules'))->toBe([
            ['id' => 'timeline', 'endpoint' => "/api/patient/me/sales/{$id}/timeline"],
            ['id' => 'appointments', 'endpoint' => "/api/patient/me/appointments?sale_id={$id}"],
            ['id' => 'documents', 'endpoint' => "/api/patient/me/documents?sale_id={$id}"],
            ['id' => 'messages', 'endpoint' => '/api/patient/me/conversations'],
            ['id' => 'forms', 'endpoint' => "/api/patient/me/forms?sale_id={$id}"],
            ['id' => 'payments', 'endpoint' => "/api/patient/me/sales/{$id}"],
            ['id' => 'results', 'endpoint' => null],
            ['id' => 'info_cards', 'endpoint' => "/api/patient/me/info-cards?sale_id={$id}"],
        ])
        ->and($response->json('data.actions'))->toBe([
            ['id' => 'upload_document', 'method' => 'POST', 'endpoint' => '/api/patient/me/documents', 'params' => ['sale_id' => $id]],
            ['id' => 'start_conversation', 'method' => 'POST', 'endpoint' => '/api/patient/me/conversations', 'params' => ['sale_id' => $id]],
        ])
        ->and($response->json('data.source'))->toBe(['system' => 'crm', 'type' => 'sale', 'id' => (string) $id]);
});

it('gives the same context on patient/{id} with the bearer and with the API key, links in that route group (criterion 1)', function (array $headers) {
    $sale = ctxSale($this->patientP, PipelineStage::SALES_IN_BEHANDELING, Department::findPrivateScanId());
    ctxOrder($sale);

    $me = ctxGet("/api/patient/me/sales/{$sale->id}/context", ctxBearer('token-p'))->assertOk()->json('data');
    $byId = ctxGet("/api/patient/kc-ctx-p/sales/{$sale->id}/context", $headers)->assertOk()->json('data');

    expect($byId['modules'][0]['endpoint'])->toBe("/api/patient/kc-ctx-p/sales/{$sale->id}/timeline")
        ->and($byId['actions'][0]['endpoint'])->toBe('/api/patient/kc-ctx-p/documents')
        ->and(json_decode(str_replace('/api/patient/kc-ctx-p/', '/api/patient/me/', json_encode($byId, JSON_UNESCAPED_SLASHES)), true))->toBe($me);
})->with([
    'bearer'  => [['Authorization' => 'Bearer token-p']],
    'API key' => [['X-API-KEY' => 'test-api-key']],
]);

it('lists the modules per brand in a fixed order (criterion 2)', function (Closure $departmentId, array $expected) {
    $sale = ctxSale($this->patientP, PipelineStage::SALES_IN_BEHANDELING, $departmentId());
    ctxOrder($sale, $departmentId() === Department::findHerniaId() ? 'Operaties' : 'Total Bodyscan');

    expect(ctxModuleIds(ctxGet("/api/patient/me/sales/{$sale->id}/context", ctxBearer('token-p'))->assertOk()))->toBe($expected);
})->with([
    'Privatescan: no insurance or aftercare'   => [fn () => Department::findPrivateScanId(), CTX_PRIVATESCAN_MODULES],
    'Herniapoli: with insurance and aftercare' => [fn () => Department::findHerniaId(), CTX_HERNIAPOLI_MODULES],
]);

it('gives per call only the context of that sale, and has no dossiers route (criterion 3)', function () {
    $first = ctxSale($this->patientP, PipelineStage::SALES_IN_BEHANDELING, Department::findPrivateScanId());
    $second = ctxSale($this->patientP, PipelineStage::SALES_IN_BEHANDELING, Department::findHerniaId());
    ctxOrder($second, 'Operaties');

    $response = ctxGet("/api/patient/me/sales/{$first->id}/context", ctxBearer('token-p'))->assertOk();
    $saleIds = collect($response->json('data.actions'))->pluck('params.sale_id')->unique()->values()->all();
    $linked = collect($response->json('data.modules'))->pluck('endpoint')->filter()
        ->reject(fn (string $endpoint) => $endpoint === '/api/patient/me/conversations');

    expect($response->json('data.sale.id'))->toBe((string) $first->id)
        ->and($response->json('data.source.id'))->toBe((string) $first->id)
        ->and($response->json('data.department.id'))->toBe('privatescan')
        ->and($saleIds)->toBe([$first->id])
        ->and($linked->every(fn (string $endpoint) => str_contains($endpoint, (string) $first->id) && ! str_contains($endpoint, (string) $second->id)))->toBeTrue();

    Artisan::call('route:list', ['--path' => 'patient', '--json' => true]);
    $uris = array_column(json_decode(Artisan::output(), true), 'uri');

    expect($uris)->toContain('api/patient/me/sales/{saleId}/context', 'api/patient/{id}/sales/{saleId}/context')
        ->and(array_filter($uris, fn (string $uri) => str_contains($uri, 'dossier')))->toBe([]);
});

it('marks a won or lost sale closed like the detail, and every action it shows works as given (criterion 4)', function (PipelineStage $stage, string $statusId) {
    Storage::fake('local');
    $sale = ctxSale($this->patientP, PipelineStage::SALES_IN_BEHANDELING, Department::findPrivateScanId());
    ctxOrder($sale, future: false);
    // Order observers recalculate the sale stage; close the sale afterwards, as the CRM does at the end.
    $sale->refresh()->update(['pipeline_stage_id' => $stage->id()]);

    $context = ctxGet("/api/patient/me/sales/{$sale->id}/context", ctxBearer('token-p'))->assertOk();
    $detail = ctxGet("/api/patient/me/sales/{$sale->id}", ctxBearer('token-p'))->assertOk();

    expect($context->json('data.is_closed'))->toBeTrue()
        ->and($context->json('data.status'))->toBe($detail->json('data.status'))
        ->and($context->json('data.status.id'))->toBe($statusId)
        ->and($context->json('data.closed_at'))->toBe($detail->json('data.closed_at'))
        ->and(array_column($context->json('data.actions'), 'id'))->toBe(['upload_document', 'start_conversation']);

    $otherFields = [
        'upload_document'    => ['name' => 'Verwijsbrief', 'file' => UploadedFile::fake()->create('brief.pdf', 10, 'application/pdf')],
        'start_conversation' => ['subject' => 'Vraag', 'category' => PatientMessageCategory::query()->where('is_active', true)->value('id'), 'body' => 'Fictieve vraag'],
    ];

    foreach ($context->json('data.actions') as $action) {
        expect($action['method'])->toBe('POST');
        $this->post($action['endpoint'], $action['params'] + $otherFields[$action['id']], ctxBearer('token-p') + ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonMissingValidationErrors('sale_id');
    }
})->with([
    'won'  => [PipelineStage::SALES_MET_SUCCES_AFGEROND, 'completed'],
    'lost' => [PipelineStage::SALES_NIET_SUCCESVOL_AFGEROND, 'closed'],
]);

it('gives a sale without department no department, no type and only the base modules (criterion 5)', function () {
    $lead = Lead::factory()->create(['department_id' => null]);
    $sale = ctxSale($this->patientP, PipelineStage::SALES_IN_BEHANDELING, null, ['lead_id' => $lead->id]);

    $response = ctxGet("/api/patient/me/sales/{$sale->id}/context", ctxBearer('token-p'))->assertOk()
        ->assertJsonPath('data.department', null)
        ->assertJsonPath('data.type', null);

    expect(ctxModuleIds($response))->toBe(CTX_BASE_MODULES);
});

it('gives a product type without own config the default features of the department (criterion 5)', function () {
    config(['patient_portal.features.privatescan.types.mriscan' => ['results']]);
    $ct = ctxSale($this->patientP, PipelineStage::SALES_IN_BEHANDELING, Department::findPrivateScanId());
    ctxOrder($ct, 'CT scan');
    $mri = ctxSale($this->patientP, PipelineStage::SALES_IN_BEHANDELING, Department::findPrivateScanId());
    ctxOrder($mri, 'MRI scan');

    expect(ctxModuleIds(ctxGet("/api/patient/me/sales/{$ct->id}/context", ctxBearer('token-p'))->assertOk()))->toBe(CTX_PRIVATESCAN_MODULES)
        ->and(ctxModuleIds(ctxGet("/api/patient/me/sales/{$mri->id}/context", ctxBearer('token-p'))->assertOk()))->toBe(['timeline', 'appointments', 'documents', 'messages', 'results', 'info_cards']);
});

it('grants no module or action outside the scopes, also when the feature is on (criterion 6)', function (array $scopes, array $modules, array $actions) {
    $sale = ctxSale($this->patientP, PipelineStage::SALES_IN_BEHANDELING, Department::findHerniaId());
    ctxOrder($sale, 'Operaties');
    $sale->load(['department', 'lead.department', 'orders.activeOrderItems']);

    $context = app(PatientSaleContextService::class)->context($this->patientP, $sale, new PatientSaleAccess('self', $scopes), 'api.patient.me.', []);

    expect($context['access']['scopes'])->toBe($scopes)
        ->and(array_column($context['modules'], 'id'))->toBe($modules)
        ->and(array_column($context['actions'], 'id'))->toBe($actions);
})->with([
    'dossier only'   => [['dossier'], ['timeline', 'appointments', 'forms', 'results', 'insurance', 'aftercare', 'info_cards'], []],
    // Ticket 23: payments needs the financial right on top of the dossier.
    'dossier and financial' => [['dossier', 'financial'], ['timeline', 'appointments', 'forms', 'payments', 'results', 'insurance', 'aftercare', 'info_cards'], []],
    'documents only'        => [['documents'], ['documents'], ['upload_document']],
    'messages only'         => [['messages'], ['messages'], ['start_conversation']],
    'no scopes'             => [[], [], []],
]);

it('answers the same 404 for a sale of Q, an unknown and a non-numeric id (criterion 7)', function (string $route) {
    $foreign = ctxSale($this->patientQ, PipelineStage::SALES_IN_BEHANDELING, Department::findPrivateScanId());
    ctxOrder($foreign);
    $headers = $route === 'me' ? ctxBearer('token-p') : $this->apiKey;
    $base = $route === 'me' ? '/api/patient/me' : '/api/patient/kc-ctx-p';

    $bodies = collect([(string) $foreign->id, '999999', 'abc'])->map(function (string $saleId) use ($base, $headers) {
        $response = ctxGet("{$base}/sales/{$saleId}/context", $headers)->assertNotFound();
        ctxExpectNoObjectData($response);

        return $response->json();
    });

    expect($bodies->unique()->count())->toBe(1)
        ->and(array_keys($bodies->first()))->toBe(['message']);
})->with('patient routes');

it('refuses another patient, a clinic account and a missing, invalid or expired credential without object data (criterion 7)', function () {
    config(['app.debug' => false]); // as in production: without the debug trace an error body is only its message
    $sale = ctxSale($this->patientQ, PipelineStage::SALES_IN_BEHANDELING, Department::findPrivateScanId());
    ctxOrder($sale);
    $role = Role::query()->firstOrCreate(['code' => RoleCode::KLINIEK_MEDEWERKER->value], Role::factory()->raw());
    User::withoutEvents(fn () => User::factory()->create(['keycloak_user_id' => 'kc-ctx-clinic', 'role_id' => $role->id, 'status' => 1, 'password' => Hash::make('Wachtwoord1!')]));

    ctxExpectNoObjectData(ctxGet("/api/patient/kc-ctx-q/sales/{$sale->id}/context", ctxBearer('token-p'))->assertForbidden());
    ctxExpectNoObjectData(ctxGet("/api/patient/me/sales/{$sale->id}/context", ctxBearer('token-clinic'))->assertForbidden());
    ctxExpectNoObjectData(ctxGet("/api/patient/kc-ctx-clinic/sales/{$sale->id}/context", ctxBearer('token-clinic'))->assertForbidden());

    foreach ([[], ctxBearer('token-invalid'), ctxBearer('token-expired'), $this->apiKey, ['X-API-KEY' => 'wrong-key']] as $headers) {
        ctxExpectNoObjectData(ctxGet("/api/patient/me/sales/{$sale->id}/context", $headers)->assertUnauthorized());
    }
});

it('checks the sale again on every underlying endpoint: nothing of Q with the sale id of Q (criterion 8)', function () {
    Storage::fake('local');
    $own = ctxSale($this->patientP, PipelineStage::SALES_IN_BEHANDELING, Department::findPrivateScanId());
    $foreign = ctxSale($this->patientQ, PipelineStage::SALES_IN_BEHANDELING, Department::findPrivateScanId());
    $foreignOrder = ctxOrder($foreign);
    $document = Activity::query()->create([
        'title'            => 'Fictieve uitslag van Q', 'type' => 'file', 'is_done' => 1, 'order_id' => $foreignOrder->id,
        'document_type_id' => DocumentType::factory()->create(['show_in_patient_portal' => true])->id,
    ]);
    $document->portalPersons()->attach($this->patientQ->id);
    ActivityFile::query()->create(['name' => 'uitslag-q.pdf', 'path' => "activities/{$document->id}/uitslag-q.pdf", 'activity_id' => $document->id]);
    $headers = ctxBearer('token-p');
    $q = $foreign->id;

    // Control: Q itself does see its document and appointment, so the absence below is the check, not missing data.
    ctxGet("/api/patient/me/documents?sale_id={$q}", ctxBearer('token-q'))->assertOk()->assertSee('Fictieve uitslag van Q');
    ctxGet("/api/patient/me/appointments?sale_id={$q}", ctxBearer('token-q'))->assertOk()->assertSee("order-{$foreignOrder->id}");

    foreach (['documents', 'appointments', 'forms', 'actions'] as $endpoint) {
        $response = ctxGet("/api/patient/me/{$endpoint}?sale_id={$q}", $headers);
        expect($response->status())->toBeIn([200, 422], $endpoint);
        expect($response->json('data') ?? [])->toBe([], $endpoint);
        $response->assertDontSee('Fictieve uitslag van Q')->assertDontSee("order-{$foreignOrder->id}");
    }

    $this->post('/api/patient/me/documents', ['name' => 'Brief', 'file' => UploadedFile::fake()->create('brief.pdf', 10, 'application/pdf'), 'sale_id' => $q], $headers + ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors('sale_id');
    $this->postJson('/api/patient/me/conversations', ['subject' => 'x', 'category' => PatientMessageCategory::query()->where('is_active', true)->value('id'), 'body' => 'x', 'sale_id' => $q], $headers)
        ->assertUnprocessable()->assertJsonValidationErrors('sale_id');
    ctxGet("/api/patient/me/sales/{$q}", $headers)->assertNotFound();
    ctxGet("/api/patient/me/sales/{$q}/timeline", $headers)->assertNotFound();
    ctxGet("/api/patient/me/sales/{$q}/context", $headers)->assertNotFound();

    $dashboardSales = ctxGet('/api/patient/me/dashboard', $headers)->assertOk()->json('data.sales');
    expect(array_column($dashboardSales, 'id'))->toBe([(string) $own->id]);
});

it('sends no counters, amounts, internal stage, co-persons or lead id, and writes nothing (criterion 9, fixed requirement 3)', function () {
    $lead = Lead::factory()->create(['department_id' => Department::findPrivateScanId()]);
    $sale = ctxSale($this->patientP, PipelineStage::SALES_IN_BEHANDELING, Department::findPrivateScanId(), ['lead_id' => $lead->id]);
    $sale->persons()->attach(Person::factory()->create(['name' => 'Fictieve Medepatiënt'])->id);
    ctxOrder($sale);

    $writes = [];
    DB::listen(function ($query) use (&$writes) {
        if (preg_match('/^\s*(insert|update|delete)\b/i', $query->sql)) {
            $writes[] = $query->sql;
        }
    });

    $response = ctxGet("/api/patient/me/sales/{$sale->id}/context", ctxBearer('token-p'))->assertOk();

    expect($writes)->toBe([]);
    foreach (['counts', 'payment_status', 'outstanding_amount', 'amount', 'features', 'clinic', 'next_appointment', 'description', 'lead_id', 'Fictieve Medepatiënt', 'Fictieve Patiënt', PipelineStage::SALES_IN_BEHANDELING->label()] as $needle) {
        $response->assertDontSee($needle, false);
    }
});

it('keeps the number of queries the same for a sale with 1 and with 5 orders (criterion 10)', function () {
    $queriesFor = function (SalesLead $sale): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        ctxGet("/api/patient/me/sales/{$sale->id}/context", ctxBearer('token-p'))->assertOk();

        return count(DB::getQueryLog());
    };

    $one = ctxSale($this->patientP, PipelineStage::SALES_IN_BEHANDELING, Department::findPrivateScanId());
    ctxOrder($one);
    $five = ctxSale($this->patientP, PipelineStage::SALES_IN_BEHANDELING, Department::findPrivateScanId());
    foreach (range(1, 5) as $i) {
        ctxOrder($five, $i % 2 === 0 ? 'MRI scan' : 'Total Bodyscan');
    }

    $queriesFor($one); // warm up caches (departments, config) so both measurements are alike
    expect($queriesFor($five))->toBe($queriesFor($one));
});

it('matches the contract fixture sale-context.json with real test data (criterion 11)', function () {
    $fixture = json_decode(file_get_contents(base_path('tests/fixtures/patient-portal/sale-context.json')), true);
    $sale = ctxSale($this->patientP, PipelineStage::SALES_IN_BEHANDELING, Department::findPrivateScanId());
    ctxOrder($sale);

    $data = ctxGet("/api/patient/me/sales/{$sale->id}/context", ctxBearer('token-p'))->assertOk()->json('data');
    $shape = fn (array $value): array => collect(Arr::dot($value))->keys()->map(fn (string $key) => preg_replace('/\.\d+(?=\.|$)/', '.*', $key))->unique()->sort()->values()->all();

    expect($shape($data))->toBe($shape($fixture['data']), 'The API and tests/fixtures/patient-portal/sale-context.json differ in fields.')
        ->and(array_column($data['modules'], 'id'))->toBe(array_column($fixture['data']['modules'], 'id'))
        ->and(array_column($data['actions'], 'id'))->toBe(array_column($fixture['data']['actions'], 'id'))
        ->and($data['access'])->toBe($fixture['data']['access'])
        ->and($data['source']['system'].'/'.$data['source']['type'])->toBe($fixture['data']['source']['system'].'/'.$fixture['data']['source']['type'])
        ->and(PatientSaleContextService::MODULES)->toContain(...array_column($fixture['data']['modules'], 'id'))
        ->and(PatientSaleAccess::SCOPES)->toBe($fixture['data']['access']['scopes']);
});
