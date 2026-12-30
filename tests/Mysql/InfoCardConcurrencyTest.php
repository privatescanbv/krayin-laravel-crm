<?php

use App\Enums\ActivityType;
use App\Models\InfoCard;
use App\Models\InfoCardRead;
use App\Models\InfoCardVariant;
use App\Models\InfoCardVersion;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PatientMandate;
use App\Models\SalesLead;
use App\Services\InfoCards\InfoCardService;
use App\Services\InfoCards\OrderInfoCardService;
use Database\Seeders\TestSeeder;
use Illuminate\Support\Facades\DB;
use Tests\MysqlTestCase;
use Webkul\Activity\Models\Activity;
use Webkul\Contact\Models\Person;
use Webkul\Product\Models\Product;
use Webkul\Product\Models\ProductGroup;
use Webkul\User\Models\User;

uses(MysqlTestCase::class);

/*
 * Ticket #282, criteria 6 and 16 on real MySQL with separate processes: publishing one language at the same moment
 * never gives a double version number or an error, and two confirmations at the same moment give one link per card
 * and one logbook line. See PrivatescanSalesConcurrencyTest for the command.
 */

/**
 * @return list<array{status: int}>
 */
function runInfoCardRace(string $script, array $arguments, array $env): array
{
    $startSignal = sys_get_temp_dir().'/ic282-start-'.uniqid();
    $processes = [];

    foreach ([1, 2] as $ignored) {
        $process = proc_open([PHP_BINARY, $script, $startSignal, ...$arguments], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path(), $env);
        $processes[] = [$process, $pipes];
    }

    usleep(1_500_000);
    touch($startSignal);

    $results = [];

    foreach ($processes as [$process, $pipes]) {
        $output = stream_get_contents($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        expect(proc_close($process))->toBe(0, $output.$errors);
        $results[] = json_decode($output, true) + ['errors' => $errors];
    }

    @unlink($startSignal);

    return $results;
}

test('two simultaneous publications of one language give versions 1 and 2, never a double number or an error', function () {
    $this->seed(TestSeeder::class);
    $user = User::query()->firstOrFail();
    $script = base_path('tests/fixtures/publish-info-card-concurrently.php');

    foreach (range(1, 3) as $round) {
        $card = InfoCard::factory()->create(['name' => "Fictieve kaart {$round}"]);
        $variant = InfoCardVariant::factory()->create(['info_card_id' => $card->id, 'language' => 'nl']);

        $results = runInfoCardRace($script, [(string) $variant->id, (string) $user->id], $this->childProcessEnvironment());

        expect(collect($results)->pluck('status')->all())->toBe([200, 200], json_encode($results))
            ->and(collect($results)->pluck('version')->sort()->values()->all())->toBe([1, 2])
            ->and(InfoCardVersion::where('info_card_variant_id', $variant->id)->orderBy('version')->pluck('version')->all())->toBe([1, 2]);
    }
});

test('two simultaneous confirmations give one link per card and one logbook line each', function () {
    $this->seed(TestSeeder::class);
    $user = User::query()->firstOrFail();
    $script = base_path('tests/fixtures/attach-info-cards-concurrently.php');
    $group = ProductGroup::factory()->create(['name' => 'MRI']);

    foreach (range(1, 3) as $round) {
        $product = Product::factory()->create(['product_group_id' => $group->id]);
        $productCard = InfoCard::factory()->create(['name' => "Productkaart {$round}"]);
        $productCard->products()->attach($product->id);
        $variant = InfoCardVariant::factory()->create(['info_card_id' => $productCard->id, 'language' => 'nl']);
        app(InfoCardService::class)->publish($variant, null, $user);

        $order = Order::factory()->create();
        foreach ([1, 2] as $ignored) {
            OrderItem::factory()->create(['order_id' => $order->id, 'product_id' => $product->id, 'person_id' => Person::factory()->create()->id]);
        }

        $results = runInfoCardRace($script, [(string) $order->id, (string) $user->id], $this->childProcessEnvironment());

        expect(collect($results)->pluck('status')->all())->toBe([200, 200], json_encode($results))
            ->and(DB::table('order_info_cards')->where('order_id', $order->id)->pluck('info_card_id')->map(fn ($id) => (int) $id)->all())->toBe([$productCard->id])
            ->and(DB::table('order_info_card_selections')->where('order_id', $order->id)->count())->toBe(1)
            ->and(Activity::where('order_id', $order->id)->where('type', ActivityType::SYSTEM)->pluck('title')->all())
            ->toBe(["Infokaart toegevoegd: Productkaart {$round}"]);
    }
});

test('two simultaneous read registrations of the same version give one row, 201 and 200, never an error (#789 criterion 12)', function () {
    $this->seed(TestSeeder::class);
    $user = User::query()->firstOrFail();
    $script = base_path('tests/fixtures/register-info-card-read-concurrently.php');
    $patient = Person::factory()->create(['keycloak_user_id' => 'kc-fictief-lezer']);
    $delegate = Person::factory()->create(['keycloak_user_id' => 'kc-fictief-gemachtigde']);

    foreach (range(1, 3) as $round) {
        $sale = SalesLead::factory()->create();
        $sale->persons()->attach($patient->id);
        $order = Order::factory()->create(['sales_lead_id' => $sale->id]);
        $card = InfoCard::factory()->create(['name' => "Leeskaart {$round}"]);
        $variant = InfoCardVariant::factory()->create(['info_card_id' => $card->id, 'language' => 'nl']);
        $version = app(InfoCardService::class)->publish($variant, null, $user);
        app(OrderInfoCardService::class)->attach($order, $card, $user->id);
        $mandate = PatientMandate::factory()->active($delegate)->create(['person_id' => $patient->id, 'sales_lead_id' => $sale->id, 'permissions' => ['dossier'], 'can_act' => true]);

        $arguments = [(string) $patient->id, (string) $sale->id, (string) $card->id, (string) $version->id];
        $self = runInfoCardRace($script, $arguments, $this->childProcessEnvironment());
        $delegated = runInfoCardRace($script, [...$arguments, (string) $mandate->id], $this->childProcessEnvironment());

        expect(collect($self)->pluck('status')->sort()->values()->all())->toBe([200, 201], json_encode($self))
            ->and(collect($delegated)->pluck('status')->sort()->values()->all())->toBe([200, 201], json_encode($delegated))
            ->and(InfoCardRead::where('sales_lead_id', $sale->id)->orderBy('relation')->get(['actor_person_id', 'relation'])->toArray())->toBe([
                ['actor_person_id' => $delegate->id, 'relation' => 'delegate'],
                ['actor_person_id' => $patient->id, 'relation' => 'self'],
            ])
            ->and(Activity::where('additional->mandate_id', $mandate->id)->where('additional->event', 'changed')->count())->toBe(1);
    }
});
