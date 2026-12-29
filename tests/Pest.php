<?php

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "uses()" function to bind a different classes or traits.
|
 */

use App\Enums\PurchasePriceType;
use App\Enums\ResourceType as ResourceTypeEnum;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PartnerProduct;
use App\Models\Resource;
use App\Models\ResourceOrderItem;
use App\Models\ResourceType;
use App\Models\Shift;
use Carbon\Carbon;
use Dom\HTMLDocument;
use Dom\XPath;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\HasApiTokens;
use Laravel\Sanctum\Sanctum;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Tests\TestCase;
use Webkul\Activity\Models\Activity;
use Webkul\Contact\Models\Person;
use Webkul\User\Models\User;

uses(TestCase::class)->in('Feature', 'Unit');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
 */

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
 */

/**
 * Get default admin which is created on fresh instance.
 *
 * @return User
 */
function getDefaultAdmin()
{
    $admin = User::orderBy('id', 'asc')->first();

    return $admin;
}

/**
 * Sanctum authenticated admin.
 */
function actingAsSanctumAuthenticatedAdmin(): HasApiTokens|Authenticatable
{
    return Sanctum::actingAs(
        getDefaultAdmin(),
        ['*']
    );
}

/**
 * Create a test user with default attributes.
 */
function makeUser(array $attrs = []): User
{
    return User::factory()->create(array_merge(['status' => 1], $attrs));
}

/**
 * Extract IDs from datagrid response.
 *
 * @param  mixed  $response
 */
function getDatagridIds($response): array
{
    $payload = $response->json();
    $records = $payload['records'] ?? [];

    return collect($records)->pluck('id')->all();
}

/**
 * Link an active partner product for the order item's product to the resource's clinic.
 */
function attachPartnerProductForOrderItemAndResource(OrderItem $orderItem, Resource $resource): PartnerProduct
{
    $resource->loadMissing('clinicDepartment');
    $clinicId = $resource->clinicDepartment->clinic_id;

    $partnerProduct = PartnerProduct::factory()->create([
        'product_id' => $orderItem->product_id,
        'active'     => true,
    ]);
    $partnerProduct->clinics()->sync([$clinicId]);

    return $partnerProduct;
}

/**
 * Give the order item and the resource the same plannable resource type (MRI scanner),
 * so the monitor booking passes its resource type check and reaches the checks under test.
 */
function matchOrderItemAndResourceType(OrderItem $orderItem, Resource $resource): void
{
    $resourceType = ResourceType::firstOrCreate(
        ['name' => ResourceTypeEnum::MRI_SCANNER->label()],
        ['description' => null]
    );

    $orderItem->update(['resource_type_id' => $resourceType->id]);
    $resource->update(['resource_type_id' => $resourceType->id]);
}

/**
 * Create a resource with a shift covering the given date (weekdays 09:00–17:00).
 */
function resourceWithShiftCovering(Carbon $date, bool $allowOutside = false): Resource
{
    $resource = Resource::factory()->create([
        'allow_outside_availability' => $allowOutside,
    ]);

    Shift::factory()->create([
        'resource_id'         => $resource->id,
        'period_start'        => $date->copy()->subDay()->toDateString(),
        'period_end'          => null,
        'available'           => true,
        'weekday_time_blocks' => [
            1 => [['from' => '09:00', 'to' => '17:00']],
            2 => [['from' => '09:00', 'to' => '17:00']],
            3 => [['from' => '09:00', 'to' => '17:00']],
            4 => [['from' => '09:00', 'to' => '17:00']],
            5 => [['from' => '09:00', 'to' => '17:00']],
            6 => [['from' => '09:00', 'to' => '17:00']],
            7 => [['from' => '09:00', 'to' => '17:00']],
        ],
    ]);

    return $resource->fresh('shifts');
}

/**
 * Create an order item booked on a clinic resource, with the given status.
 * Observers force status to "planned" on create, so it is set directly afterwards.
 */
function createOrderItemForClinic(
    Order $order,
    Person $person,
    Resource $resource,
    string $status,
    ?Carbon $from = null,
): OrderItem {
    $from ??= now();

    $item = OrderItem::factory()->create([
        'order_id'  => $order->id,
        'person_id' => $person->id,
    ]);

    ResourceOrderItem::create([
        'resource_id'  => $resource->id,
        'orderitem_id' => $item->id,
        'from'         => $from,
        'to'           => $from->copy()->addHour(),
    ]);

    DB::table('order_items')->where('id', $item->id)->update(['status' => $status]);
    $item->refresh();

    return $item;
}

/**
 * Attach a MAIN purchase price (all value in the "misc" component) to an order item.
 */
function createMainPurchasePrice(OrderItem $item, float $amount): void
{
    $item->purchasePrice()->create([
        'type'                      => PurchasePriceType::MAIN,
        'purchase_price_misc'       => $amount,
        'purchase_price_doctor'     => 0,
        'purchase_price_cardiology' => 0,
        'purchase_price_clinic'     => 0,
        'purchase_price_radiology'  => 0,
        'purchase_price'            => $amount,
    ]);
}

/**
 * The insurance audit records: restricted system activities (`additional.audit = insurance`).
 */
function insuranceAudit(): Builder
{
    return Activity::query()->where('type', 'system')->where('additional->audit', Activity::AUDIT_INSURANCE);
}

/**
 * Bearer headers for a patient-portal call as the Keycloak user $subject (API keys off, token mocked).
 *
 * @return array{Authorization: string}
 */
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

/**
 * Base URL of the logged-in patient routes: patient/{id} with the Keycloak id, or patient/me for a bearer
 * (ticket PatientPortaal 04). Use with the dataset "patient routes".
 */
function patientUrl(string $route, string $keycloakUserId, string $path = ''): string
{
    $base = $route === 'me' ? '/api/patient/me' : "/api/patient/{$keycloakUserId}";

    return $path === '' ? $base : "{$base}/{$path}";
}

dataset('patient routes', ['patient/{id}' => ['id'], 'patient/me' => ['me']]);

/**
 * Assert that every occurrence of $needle in the page is shown literally: text inside the Vue-mounted #app or
 * inside a Vue x-template must sit in a v-pre element, otherwise Vue compiles "{{ ... }}" as a template.
 *
 * @return int Number of occurrences found (in the page and its x-templates)
 */
function expectTextNotCompiledByVue(string $html, string $needle): int
{
    $occurrences = 0;

    $inspect = function (string $markup, bool $isTemplate) use (&$inspect, &$occurrences, $needle): void {
        $document = HTMLDocument::createFromString($markup, LIBXML_NOERROR | \Dom\HTML_NO_DEFAULT_NS);
        $xpath = new XPath($document);

        foreach ($xpath->query('//script[@type="text/x-template"]') as $template) {
            $inspect($template->textContent, true);
        }

        foreach ($xpath->query('//text()[not(ancestor::script)]') as $text) {
            if (! str_contains($text->textContent, $needle)) {
                continue;
            }

            if (! $isTemplate && $xpath->query('ancestor::*[@id="app"]', $text)->length === 0) {
                continue;
            }

            $occurrences++;

            expect($xpath->query('ancestor::*[@v-pre]', $text)->length)
                ->toBeGreaterThan(0, "Text \"{$needle}\" is compiled by Vue: <{$text->parentNode->nodeName}> has no v-pre ancestor.");
        }
    };

    $inspect($html, false);

    return $occurrences;
}

/**
 * Make the app behave as during a web request: the exception report handler in bootstrap/app.php skips
 * logging in the console, so tests of that log need this. The app is rebuilt for every test.
 */
function runAsWebRequest(): void
{
    (fn () => $this->isRunningInConsole = false)->call(app());
}

/**
 * Collect everything written to the log (message and context) while the test runs, as one JSON string per entry.
 *
 * @return ArrayObject<int, string|false>
 */
function captureLogEntries(): ArrayObject
{
    $entries = new ArrayObject;

    Event::listen(MessageLogged::class, function (MessageLogged $event) use ($entries): void {
        $entries[] = json_encode(['level' => $event->level, 'message' => $event->message, 'context' => $event->context]);
    });

    return $entries;
}
