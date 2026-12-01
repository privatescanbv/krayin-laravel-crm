<?php

use App\Enums\FormStatus;
use App\Enums\FormType;
use App\Models\Anamnesis;
use App\Models\AnamnesisGvlForm;
use App\Models\GvlFormAnswer;
use App\Services\Anamnesis\GvlFormService;
use Database\Seeders\TestSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Webkul\Activity\Models\Activity;
use Webkul\Lead\Models\Lead;

beforeEach(function () {
    $this->seed(TestSeeder::class);
    Http::preventStrayRequests();

    config([
        'services.portal.patient.api_url'   => 'http://forms',
        'services.portal.patient.api_token' => 'test-token',
    ]);
});

function answerLink(string $formId, FormStatus $status = FormStatus::New, FormType $type = FormType::PrivateScan): AnamnesisGvlForm
{
    return AnamnesisGvlForm::create([
        'anamnesis_id'    => Anamnesis::factory()->create(['lead_id' => Lead::factory(), 'sales_id' => null])->id,
        'gvl_form_id'     => $formId,
        'gvl_form_status' => $status,
        'gvl_form_type'   => $type,
        'completed_at'    => $status === FormStatus::Completed ? now() : null,
    ]);
}

function fakeFormAnswers(string $status = 'completed'): void
{
    Http::fake(['forms/api/forms/*' => Http::response(['data' => [
        'status' => $status,
        'fields' => [
            'achternaam'                => ['Achternaam', 'Jansen'],
            'handtekening'              => ['Handtekening', 'data:image/png;base64,xyz'],
            'step2_rookt'               => ['Rookt u?', 'ja'],
            'step2_roken_beschrijving'  => ['Hoeveel?', 'Een pakje'],
        ],
    ]])]);
}

test('completing a form stores only the mapped answers, encrypted and logged without content', function () {
    answerLink('501');
    fakeFormAnswers();
    Log::spy();

    app(GvlFormService::class)->updateStatus('501', FormStatus::Completed);

    expect(GvlFormAnswer::sole()->answers)->toBe(['step2_rookt' => 'ja', 'step2_roken_beschrijving' => 'Een pakje'])
        ->and(DB::table('gvl_form_answers')->value('answers'))->not->toContain('pakje')
        ->and(Activity::where('title', 'like', '%antwoorden opgehaald%')->count())->toBe(1)
        ->and(Activity::pluck('additional')->toJson())->not->toContain('pakje');

    Log::shouldNotHaveReceived('info', fn (string $message, array $context = []) => str_contains(json_encode($context), 'pakje'));
});

test('a failing forms app does not break the status update', function () {
    $link = answerLink('502');
    Http::fake(['forms/*' => Http::response('storing', 500)]);

    app(GvlFormService::class)->updateStatus('502', FormStatus::Completed);

    expect($link->refresh()->gvl_form_status)->toBe(FormStatus::Completed)
        ->and(GvlFormAnswer::count())->toBe(0);
});

test('the command fetches only completed questionnaires that are missing', function () {
    answerLink('601', FormStatus::Completed);
    answerLink('602', FormStatus::New);
    answerLink('603', FormStatus::Completed, FormType::HerniaBackPainForm);
    answerLink('604', FormStatus::Completed);
    GvlFormAnswer::factory()->create(['gvl_form_id' => '604']);
    GvlFormAnswer::factory()->create(['gvl_form_id' => '699']);
    fakeFormAnswers();

    $this->artisan('anamnesis:fetch-form-answers')
        ->expectsOutput('Opgehaald: 1, mislukt: 0, verwijderd: 1')
        ->assertSuccessful();

    expect(GvlFormAnswer::pluck('gvl_form_id')->sort()->values()->all())->toBe(['601', '604']);
    Http::assertSentCount(1);
});

test('a form the portal does not report as completed is not stored', function () {
    answerLink('605', FormStatus::Completed);
    fakeFormAnswers('step2');

    $this->artisan('anamnesis:fetch-form-answers')->assertSuccessful();

    expect(GvlFormAnswer::count())->toBe(0);
});

test('answers are removed together with the last link to the form', function () {
    $first = answerLink('701', FormStatus::Completed);
    $second = answerLink('701', FormStatus::Completed);
    GvlFormAnswer::factory()->create(['gvl_form_id' => '701']);

    $first->delete();
    expect(GvlFormAnswer::count())->toBe(1);

    $second->delete();
    expect(GvlFormAnswer::count())->toBe(0);
});

function runBackfillMigration(): void
{
    (require database_path('migrations/2026_12_01_100000_fetch_existing_gvl_form_answers.php'))->up();
}

test('the backfill migration fetches the history, including forms older than the safety net', function () {
    answerLink('801', FormStatus::Completed)->update(['completed_at' => now()->subMonths(3)]);
    fakeFormAnswers();

    runBackfillMigration();

    expect(GvlFormAnswer::pluck('gvl_form_id')->all())->toBe(['801']);
});

test('the backfill migration stays pending when the forms app is unreachable', function () {
    answerLink('802', FormStatus::Completed);
    Http::fake(['forms/*' => Http::response('storing', 500)]);

    expect(fn () => runBackfillMigration())->toThrow(RuntimeException::class, 'mislukt: 1');
});

test('the backfill migration does nothing without a forms api token', function () {
    answerLink('803', FormStatus::Completed);
    config(['services.portal.patient.api_token' => null]);

    runBackfillMigration();

    Http::assertNothingSent();
});
