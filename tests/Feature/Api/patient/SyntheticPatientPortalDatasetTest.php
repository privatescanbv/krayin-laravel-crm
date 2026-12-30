<?php

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PatientMandate;
use App\Models\PatientShare;
use App\Models\ResourceOrderItem;
use App\Models\SalesLead;
use App\Services\PatientPortal\SyntheticPatientPortalDataset;
use Database\Seeders\TestSeeder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Webkul\Activity\Models\Activity;
use Webkul\Contact\Models\Person;
use Webkul\Lead\Models\Lead;

/*
 * Ticket #792, criterion 11: `patient-portal:synthetic-dataset` makes the fictitious acceptance set (2 patients, 2 sales
 * from a lead, a planned appointment with an order line and booking, a mandate and a share), refuses in production and changes nothing when repeated.
 */

beforeEach(function () {
    $this->seed(TestSeeder::class);
    Storage::fake('local');
    Mail::fake();
});

/**
 * @return array<string, int>
 */
function syntheticCounts(): array
{
    return [
        'persons'  => Person::query()->count(),
        'leads'    => Lead::query()->count(),
        'sales'    => SalesLead::query()->count(),
        'orders'   => Order::query()->count(),
        'lines'    => OrderItem::query()->count(),
        'bookings' => ResourceOrderItem::query()->count(),
        'files'    => Activity::query()->where('type', 'file')->count(),
        'mandates' => PatientMandate::query()->count(),
        'shares'   => PatientShare::query()->count(),
    ];
}

it('creates two patients with a sale each, an active mandate of A for B and a share, with fictitious data only', function () {
    $this->artisan('patient-portal:synthetic-dataset')->assertSuccessful()->expectsOutputToContain('Link-token van de share');

    $a = Person::query()->where('external_id', SyntheticPatientPortalDataset::PATIENT_A)->sole();
    $b = Person::query()->where('external_id', SyntheticPatientPortalDataset::PATIENT_B)->sole();
    $saleA = SalesLead::query()->where('name', SyntheticPatientPortalDataset::SALE_A)->sole();
    $saleB = SalesLead::query()->where('name', SyntheticPatientPortalDataset::SALE_B)->sole();
    $mandate = PatientMandate::query()->sole();
    $share = PatientShare::query()->with('documents')->sole();
    $line = OrderItem::query()->with(['order', 'product.productType', 'resourceOrderItems.resource.clinic'])->sole();
    $booking = $line->resourceOrderItems->sole();

    expect($a->keycloak_user_id)->toBe(SyntheticPatientPortalDataset::PATIENT_A)
        ->and($saleA->lead->name)->toBe('Anna Synthetisch')
        ->and($saleB->lead->name)->toBe('Bram Synthetisch')
        ->and([$line->order->sales_lead_id, $line->person_id])->toBe([$saleA->id, $a->id])
        ->and($line->product->productType?->name)->not->toBeNull()
        ->and($booking->from->equalTo($line->order->first_examination_at))->toBeTrue()
        ->and($booking->to->diffInMinutes($booking->from, true))->toEqual(60)
        ->and($booking->resource->clinic->name)->toBe('Synthetische kliniek (fictief)')
        ->and($booking->resource->clinic->emails[0]['value'])->toEndWith('@example.com')
        ->and($saleA->persons()->pluck('persons.id')->all())->toBe([$a->id])
        ->and($saleB->persons()->pluck('persons.id')->all())->toBe([$b->id])
        ->and($mandate->status()->value)->toBe('active')
        ->and([$mandate->person_id, $mandate->recipient_person_id, $mandate->sales_lead_id])->toBe([$a->id, $b->id, $saleA->id])
        ->and($share->person_id)->toBe($a->id)
        ->and($share->documents)->toHaveCount(1)
        ->and(collect([$a->emails[0]['value'], $b->emails[0]['value'], $share->recipient_email, $mandate->recipient_email]))
        ->each->toEndWith('@example.com');

    // No Keycloak and no mail: nothing leaves the CRM.
    Mail::assertNothingOutgoing();
});

it('changes nothing when run again, and only links the given Keycloak test accounts', function () {
    $this->artisan('patient-portal:synthetic-dataset')->assertSuccessful();
    $before = syntheticCounts();

    $this->artisan('patient-portal:synthetic-dataset', ['--patient-a-keycloak' => 'kc-test-a', '--patient-b-keycloak' => 'kc-test-b'])
        ->assertSuccessful()
        ->expectsOutputToContain('De share bestond al');

    expect(syntheticCounts())->toBe($before)
        ->and(Person::query()->where('external_id', SyntheticPatientPortalDataset::PATIENT_A)->value('keycloak_user_id'))->toBe('kc-test-a')
        ->and(Person::query()->where('external_id', SyntheticPatientPortalDataset::PATIENT_B)->value('keycloak_user_id'))->toBe('kc-test-b');
});

it('refuses to run in production and creates nothing', function () {
    $before = syntheticCounts();
    app()->detectEnvironment(fn () => 'production');

    $this->artisan('patient-portal:synthetic-dataset')->assertFailed()->expectsOutputToContain('niet in productie');

    expect(syntheticCounts())->toBe($before);
});
