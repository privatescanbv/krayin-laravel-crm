<?php

use App\Enums\PipelineStage;
use App\Models\Clinic;
use App\Models\DocumentType;
use App\Models\Inkoop\InkoopInvoice;
use App\Models\Order;
use App\Models\PatientMandate;
use App\Models\PatientMessage;
use App\Models\SalesLead;
use Database\Seeders\TestSeeder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Webkul\Activity\Models\Activity;
use Webkul\Activity\Models\File as ActivityFile;
use Webkul\Contact\Models\Person;

/*
 * Ticket PatientPortaal 29: invoices and offers through the existing document routes. An offer is the order; an invoice
 * a PDF of type "Financieel" on an order, visible once published. P is the patient with sale S1 (orders O1, O2) and S2,
 * D a delegate of P on S1, Q another patient. Full middleware stack, Socialite mocked; fictitious data.
 */

beforeEach(function () {
    $this->seed(TestSeeder::class);
    config(['api.keys' => ['test-api-key']]);
    Storage::fake('local');

    $provider = Mockery::mock();
    $provider->shouldReceive('userFromToken')->andReturnUsing(function (string $token) {
        $user = new SocialiteUser;
        $user->setRaw(['sub' => "kc-{$token}"]);

        return $user->map(['id' => "kc-{$token}", 'email' => "{$token}@example.com"]);
    });
    Socialite::shouldReceive('driver')->with('keycloak')->andReturn($provider);

    $this->patient = Person::factory()->create(['keycloak_user_id' => 'kc-p']);
    $this->delegate = Person::factory()->create(['keycloak_user_id' => 'kc-d']);
    $this->other = Person::factory()->create(['keycloak_user_id' => 'kc-q']);

    $this->s1 = financialSale($this->patient);
    $this->s2 = financialSale($this->patient);
    $this->o1 = Order::factory()->create(['sales_lead_id' => $this->s1->id]);
    $this->o2 = Order::factory()->create(['sales_lead_id' => $this->s1->id]);
    $this->financialTypeId = DocumentType::idForKey(DocumentType::KEY_FINANCIAL);
});

function financialSale(Person $person): SalesLead
{
    $sale = SalesLead::factory()->create(['pipeline_stage_id' => PipelineStage::SALES_IN_BEHANDELING->id()]);
    $sale->persons()->attach($person->id);

    return $sale;
}

function financialCall(string $as, string $path): TestResponse
{
    return test()->getJson("/api/patient/me/{$path}", ['Authorization' => "Bearer {$as}"]);
}

/**
 * A PDF of type "Financieel" (invoice) on an order or a sale, published to $publishTo unless null.
 *
 * @param  array<string, mixed>  $on  order_id or sales_lead_id
 */
function invoicePdf(array $on, ?Person $publishTo, string $title = 'Factuur', ?int $typeId = null): ActivityFile
{
    $activity = Activity::query()->create($on + [
        'title'            => $title,
        'type'             => 'file',
        'is_done'          => 1,
        'document_type_id' => $typeId ?? DocumentType::idForKey(DocumentType::KEY_FINANCIAL),
    ]);

    if ($publishTo !== null) {
        $activity->portalPersons()->attach($publishTo->id);
    }

    $file = ActivityFile::query()->create(['name' => 'factuur-fictief.pdf', 'path' => "activities/{$activity->id}/factuur-fictief.pdf", 'activity_id' => $activity->id]);
    Storage::disk('local')->put($file->path, '%PDF-1.4 fictief');

    return $file;
}

/**
 * The same file made into a purchase invoice of a clinic (inkoop), as InkoopController does.
 */
function asPurchaseInvoice(ActivityFile $file): ActivityFile
{
    InkoopInvoice::query()->create(['clinic_id' => Clinic::factory()->create()->id, 'activity_id' => $file->activity_id, 'pdf_path' => 'inkoop_invoices/fictief.pdf', 'invoice_number' => 'FICTIEF-001']);

    return $file;
}

function financialMandate(array $permissions, ?SalesLead $sale = null): PatientMandate
{
    return PatientMandate::factory()->active(test()->delegate)->create([
        'person_id'     => test()->patient->id,
        'sales_lead_id' => ($sale ?? test()->s1)->id,
        'permissions'   => $permissions,
    ]);
}

/**
 * @return list<array{event: string, outcome: string}>
 */
function delegateAccessRecords(): array
{
    return Activity::query()->where('additional->audit', Activity::AUDIT_MANDATE_ACCESS)->orderBy('id')->get()
        ->map(fn (Activity $row) => ['event' => $row->additional['event'], 'outcome' => $row->additional['outcome']])->all();
}

it('lists a published invoice on each order in the list of the right dossier and downloads it (criterium 1)', function () {
    $onO1 = invoicePdf(['order_id' => $this->o1->id], $this->patient);
    $onO2 = invoicePdf(['order_id' => $this->o2->id], $this->patient);
    $onS2 = invoicePdf(['sales_lead_id' => $this->s2->id], $this->patient);

    $list = financialCall('p', "documents?sale_id={$this->s1->id}&type={$this->financialTypeId}")->assertOk()
        ->assertJsonPath('meta.total', 2);
    expect(array_column($list->json('data'), 'id'))->toEqualCanonicalizing([$onO1->id, $onO2->id])
        ->and(array_unique(array_column(array_column($list->json('data'), 'sale'), 'id')))->toBe([(string) $this->s1->id])
        ->and(array_column($list->json('data'), 'type'))->each->toBe(['id' => $this->financialTypeId, 'key' => 'financial', 'label' => 'Financieel']);

    financialCall('p', "documents?sale_id={$this->s2->id}&type={$this->financialTypeId}")->assertOk()->assertJsonPath('data.0.id', $onS2->id)->assertJsonPath('meta.total', 1);
    financialCall('p', "sales/{$this->s1->id}")->assertOk()->assertJsonPath('data.counts.documents', 2);

    $download = financialCall('p', "documents/{$onO2->id}/download")->assertOk();
    expect($download->headers->get('content-disposition'))->toContain('factuur-fictief.pdf');
    $this->getJson("/api/patient/kc-p/documents/{$onO1->id}/download", ['X-API-KEY' => 'test-api-key'])->assertOk();
});

it('keeps an unpublished invoice out of the list, the counts and the download (criterium 2)', function () {
    $unpublished = invoicePdf(['order_id' => $this->o1->id], null);

    financialCall('p', "documents?sale_id={$this->s1->id}&type={$this->financialTypeId}")->assertOk()->assertJsonPath('meta.total', 0);
    financialCall('p', "sales/{$this->s1->id}")->assertOk()->assertJsonPath('data.counts.documents', 0);
    financialCall('p', "documents/{$unpublished->id}/download")->assertNotFound();
    $this->getJson("/api/patient/kc-p/documents/{$unpublished->id}/download", ['X-API-KEY' => 'test-api-key'])->assertNotFound();
});

it('gives 404 for the invoice of another patient, also on a direct download or read (criterium 3)', function () {
    $saleOfQ = financialSale($this->other);
    $orderOfQ = Order::factory()->create(['sales_lead_id' => $saleOfQ->id]);
    $invoiceOfQ = invoicePdf(['order_id' => $orderOfQ->id], $this->other);

    financialCall('p', "documents/{$invoiceOfQ->id}/download")->assertNotFound();
    $this->getJson("/api/patient/kc-p/documents/{$invoiceOfQ->id}/download", ['X-API-KEY' => 'test-api-key'])->assertNotFound();
    $this->postJson("/api/patient/me/documents/{$invoiceOfQ->id}/read", [], ['Authorization' => 'Bearer p'])->assertNotFound();
    $this->postJson("/api/patient/kc-p/documents/{$invoiceOfQ->id}/read", [], ['X-API-KEY' => 'test-api-key'])->assertNotFound();
    financialCall('p', "documents?sale_id={$saleOfQ->id}")->assertOk()->assertJsonPath('data', [])->assertJsonPath('meta.total', 0);

    financialCall('q', "documents/{$invoiceOfQ->id}/download")->assertOk();
});

it('never shows a purchase invoice to the patient, even when linked to an order of the patient and published (criterium 4)', function () {
    $purchase = asPurchaseInvoice(invoicePdf(['order_id' => $this->o1->id], $this->patient, 'Inkoopfactuur kliniek'));
    $conversation = Activity::query()->create(['type' => 'patient_message', 'title' => 'Vraag', 'person_id' => $this->patient->id, 'sales_lead_id' => $this->s1->id]);
    PatientMessage::factory()->create(['person_id' => $this->patient->id, 'activity_id' => $conversation->id, 'sales_lead_id' => $this->s1->id, 'attachment_activity_id' => $purchase->activity_id]);

    financialCall('p', 'documents')->assertOk()->assertJsonPath('meta.total', 0);
    financialCall('p', "documents?sale_id={$this->s1->id}&type={$this->financialTypeId}")->assertOk()->assertJsonPath('meta.total', 0);
    financialCall('p', "sales/{$this->s1->id}")->assertOk()->assertJsonPath('data.counts.documents', 0);
    financialCall('p', 'dashboard')->assertOk()->assertJsonPath('data.unread_documents', 0);
    financialCall('p', 'messages')->assertOk()->assertJsonPath('data.0.attachments', []);
    financialCall('p', "documents/{$purchase->id}/download")->assertNotFound();

    $mandate = financialMandate(['dossier', 'documents', 'financial']);
    financialCall('d', "mandates/{$mandate->id}/documents")->assertOk()->assertJsonPath('meta.total', 0);
    financialCall('d', "mandates/{$mandate->id}/documents/{$purchase->id}/download")->assertNotFound();
});

it('shows invoices to a delegate only with documents and financial, only of the sale of the mandate (criterium 5)', function () {
    $invoice = invoicePdf(['order_id' => $this->o1->id], $this->patient);
    $report = invoicePdf(['order_id' => $this->o1->id], $this->patient, 'Uitslag', DocumentType::idForKey(DocumentType::KEY_REPORT));
    $invoiceS2 = invoicePdf(['sales_lead_id' => $this->s2->id], $this->patient);
    $conversation = Activity::query()->create(['type' => 'patient_message', 'title' => 'Vraag', 'person_id' => $this->patient->id, 'sales_lead_id' => $this->s1->id]);
    PatientMessage::factory()->create(['person_id' => $this->patient->id, 'activity_id' => $conversation->id, 'sales_lead_id' => $this->s1->id, 'attachment_activity_id' => $invoice->activity_id]);

    // Documents and financial: the invoices of S1, not of S2.
    $full = financialMandate(['dossier', 'documents', 'financial']);
    financialCall('d', "mandates/{$full->id}/documents?type={$this->financialTypeId}")->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $invoice->id)
        ->assertJsonPath('data.0.download_url', route('api.patient.me.mandate-access.documents.download', ['mandateId' => $full->id, 'documentId' => $invoice->id]));
    financialCall('d', "mandates/{$full->id}/sales/{$this->s1->id}")->assertOk()->assertJsonPath('data.counts.documents', 2);
    financialCall('d', "mandates/{$full->id}/documents/{$invoice->id}/download")->assertOk();
    financialCall('d', "mandates/{$full->id}/documents/{$invoiceS2->id}/download")->assertNotFound();
    $full->update(['revoked_at' => now()]);

    // Documents only (also an existing mandate from before this ticket): no invoices in list, counts or attachments; a direct download 403 + denied.
    $documentsOnly = financialMandate(['dossier', 'documents', 'messages']);
    $before = count(delegateAccessRecords());
    financialCall('d', "mandates/{$documentsOnly->id}/documents")->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $report->id);
    financialCall('d', "mandates/{$documentsOnly->id}/documents?type={$this->financialTypeId}")->assertOk()->assertJsonPath('data', [])->assertJsonPath('meta.total', 0);
    financialCall('d', "mandates/{$documentsOnly->id}/sales/{$this->s1->id}")->assertOk()->assertJsonPath('data.counts.documents', 1);
    financialCall('d', "mandates/{$documentsOnly->id}/messages")->assertOk()->assertJsonPath('data.0.attachments', []);
    financialCall('d', "mandates/{$documentsOnly->id}/documents/{$invoice->id}/download")->assertForbidden();
    financialCall('d', "mandates/{$documentsOnly->id}/documents/{$invoiceS2->id}/download")->assertNotFound();
    financialCall('d', "mandates/{$documentsOnly->id}/documents/{$report->id}/download")->assertOk();

    expect(array_slice(delegateAccessRecords(), $before))->toBe([
        ['event' => 'viewed', 'outcome' => 'success'],
        ['event' => 'viewed', 'outcome' => 'success'],
        ['event' => 'viewed', 'outcome' => 'success'],
        ['event' => 'viewed', 'outcome' => 'success'],
        ['event' => 'downloaded', 'outcome' => 'denied'],
        ['event' => 'downloaded', 'outcome' => 'success'],
    ]);
    $denied = Activity::query()->where('additional->audit', Activity::AUDIT_MANDATE_ACCESS)->get()->firstWhere('additional.outcome', 'denied');
    expect(json_encode($denied->additional))->not->toContain('factuur-fictief')->not->toContain('Factuur');
    $history = collect(financialCall('p', 'access-history?per_page=100')->assertOk()->json('data'));
    expect($history->where('outcome', 'denied')->where('action', 'downloaded'))->toHaveCount(1);
    $documentsOnly->update(['revoked_at' => now()]);

    // Financial without documents: no document access at all.
    $financialOnly = financialMandate(['dossier', 'financial']);
    financialCall('d', "mandates/{$financialOnly->id}/documents")->assertForbidden();
    financialCall('d', "mandates/{$financialOnly->id}/documents/{$invoice->id}/download")->assertForbidden();

    // The patient always sees everything.
    financialCall('p', "documents?sale_id={$this->s1->id}")->assertOk()->assertJsonPath('meta.total', 2);
});

it('returns an empty list without invoices: no fictitious documents or amounts (criterium 6)', function () {
    $list = financialCall('p', "documents?sale_id={$this->s1->id}&type={$this->financialTypeId}")->assertOk()
        ->assertJsonPath('data', [])->assertJsonPath('meta.total', 0);
    expect($list->getContent())->not->toContain('amount')->not->toContain('invoice');
    financialCall('p', "sales/{$this->s1->id}")->assertOk()->assertJsonPath('data.counts.documents', 0);
});

it('returns exactly the document fields, without internal financial fields (criterium 7)', function () {
    invoicePdf(['order_id' => $this->o1->id], $this->patient);

    $document = financialCall('p', "documents?sale_id={$this->s1->id}&type={$this->financialTypeId}")->assertOk()->json('data.0');

    expect(array_keys($document))->toBe([
        'id', 'patient_id', 'sale', 'is_read', 'processing_status', 'rejection_reason', 'type', 'group', 'title',
        'description', 'file_name', 'mime_type', 'size', 'download_url', 'is_shareable', 'created_at',
    ])->and(array_keys($document['type']))->toBe(['id', 'key', 'label'])
        ->and(array_keys($document['sale']))->toBe(['id', 'label']);
});

it('gives each document type a key that stays after renaming, and hides types not shown in the portal (criterium 8)', function () {
    DocumentType::query()->whereKey($this->financialTypeId)->update(['name' => 'Facturen en offertes']);
    $hidden = DocumentType::factory()->create(['show_in_patient_portal' => false, 'name' => 'Intern']);
    $hiddenDocument = invoicePdf(['order_id' => $this->o1->id], $this->patient, 'Intern', $hidden->id);
    invoicePdf(['order_id' => $this->o1->id], $this->patient);

    $types = collect(financialCall('p', 'document-types')->assertOk()->json('data'));
    expect($types->firstWhere('id', $this->financialTypeId))->toBe(['id' => $this->financialTypeId, 'key' => 'financial', 'label' => 'Facturen en offertes'])
        ->and($types->pluck('id'))->not->toContain($hidden->id)
        ->and($types->every(fn (array $type) => array_keys($type) === ['id', 'key', 'label']))->toBeTrue();

    financialCall('p', "documents?sale_id={$this->s1->id}")->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.type.key', 'financial');
    financialCall('p', "documents/{$hiddenDocument->id}/download")->assertNotFound();
    $this->postJson("/api/patient/me/documents/{$hiddenDocument->id}/read", [], ['Authorization' => 'Bearer p'])->assertNotFound();
});
