<?php

use App\Services\LeadValidationService;
use App\Services\PersonValidationService;
use Database\Seeders\TestSeeder;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\DB;
use Webkul\Activity\Models\Activity;
use Webkul\Contact\Models\Person;
use Webkul\Lead\Models\Lead;

beforeEach(function () {
    $this->seed(TestSeeder::class);
});

/** Ciphertext that the current APP_KEY cannot read. */
function foreignCiphertext(string $plain = '123456782'): string
{
    return (new Encrypter(random_bytes(32), config('app.cipher')))->encryptString($plain);
}

/** @return class-string<Person|Lead> */
function bsnModel(string $kind): string
{
    return $kind === 'person' ? Person::class : Lead::class;
}

function rawBsn(Person|Lead $model): ?string
{
    return DB::table($model->getTable())->where('id', $model->id)->value('national_identification_number');
}

test('saving the same bsn again is not a change', function (string $kind) {
    $model = bsnModel($kind)::factory()->create(['national_identification_number' => '123456782']);
    $stored = rawBsn($model);
    $activities = Activity::count();

    $model->update(['national_identification_number' => '123456782']);

    expect(rawBsn($model))->toBe($stored)
        ->and(Activity::count())->toBe($activities);
})->with(['person', 'lead']);

test('a changed bsn is logged with only its last three digits', function (string $kind) {
    $model = bsnModel($kind)::factory()->create(['national_identification_number' => '123456345']);

    $model->update(['national_identification_number' => '987654299']);

    $activity = Activity::where('additional->attribute', 'BSN')->latest('id')->firstOrFail();
    $logged = json_encode($activity->additional);

    expect($activity->additional['old'])->toBe(['value' => null, 'label' => '******345'])
        ->and($activity->additional['new'])->toBe(['value' => null, 'label' => '******299'])
        ->and($logged)->not->toContain('123456345')
        ->and($logged)->not->toContain('987654299')
        ->and($logged)->not->toContain('eyJpdiI6')
        ->and($model->fresh()->national_identification_number)->toBe('987654299');
})->with(['person', 'lead']);

test('the log tells empty, unreadable and short values apart without leaking them', function () {
    $person = Person::factory()->create(['national_identification_number' => null]);
    $latest = fn () => Activity::where('additional->attribute', 'BSN')->latest('id')->firstOrFail()->additional;

    $person->update(['national_identification_number' => '12']);
    expect($latest()['old']['label'])->toBe('leeg')
        ->and($latest()['new']['label'])->toBe('**');

    DB::table('persons')->where('id', $person->id)->update(['national_identification_number' => foreignCiphertext()]);
    $person = $person->fresh();
    $person->update(['national_identification_number' => '123456345']);

    expect($latest()['old']['label'])->toBe('verborgen')
        ->and($latest()['new']['label'])->toBe('******345');
});

test('the person model stores no portal password, so there is nothing to log (ticket PatientPortaal 06)', function () {
    $person = Person::factory()->create(['password' => 'eerste-wachtwoord']);

    $person->password = 'tweede-wachtwoord';
    $person->save();

    expect(DB::table('persons')->where('id', $person->id)->value('password'))->toBeNull()
        ->and(Activity::where('additional->attribute', 'Portaalwachtwoord')->count())->toBe(0)
        ->and(Activity::pluck('additional')->toJson())->not->toContain('wachtwoord');
});

test('an unreadable bsn reads as empty and survives saving an empty form field', function () {
    $person = Person::factory()->create();
    $foreign = foreignCiphertext();
    DB::table('persons')->where('id', $person->id)->update(['national_identification_number' => $foreign]);
    $person = $person->fresh();

    expect($person->national_identification_number)->toBeNull();

    $person->update(['national_identification_number' => '', 'first_name' => 'Gewijzigd']);

    expect(rawBsn($person))->toBe($foreign);
});

test('ciphertext is never encrypted again and a new bsn replaces an unreadable one', function () {
    $person = Person::factory()->create();
    $foreign = foreignCiphertext();

    $person->update(['national_identification_number' => $foreign]);
    expect(rawBsn($person))->toBe($foreign);

    $person->update(['national_identification_number' => '123456782']);
    expect($person->fresh()->national_identification_number)->toBe('123456782');
});

test('legacy plaintext stays readable', function () {
    $person = Person::factory()->create();
    DB::table('persons')->where('id', $person->id)->update(['national_identification_number' => '123456782']);

    expect($person->fresh()->national_identification_number)->toBe('123456782');
});

test('bsn input longer than the column can hold encrypted is rejected', function () {
    foreach ([LeadValidationService::getValidationRules(request()), PersonValidationService::getValidationRules(request())] as $rules) {
        expect($rules['national_identification_number'])->toContain('max:20');
    }
});

test('the activity log migration removes stored values but keeps the entry', function () {
    $values = ['value' => foreignCiphertext(), 'label' => foreignCiphertext()];
    $plain = Activity::create(['type' => 'system', 'title' => 'x', 'additional' => ['attribute' => 'password', 'old' => $values, 'new' => $values]]);
    $double = Activity::create(['type' => 'system', 'title' => 'x']);
    DB::table('activities')->where('id', $double->id)->update([
        'additional' => json_encode(json_encode(['attribute' => 'national_identification_number', 'new' => $values])),
    ]);
    $other = Activity::create(['type' => 'system', 'title' => 'x', 'additional' => ['attribute' => 'Voornaam', 'new' => ['value' => 'password', 'label' => 'password']]]);

    (require database_path('migrations/2026_12_01_110001_remove_secret_values_from_activity_log.php'))->up();

    $raw = DB::table('activities')->whereIn('id', [$plain->id, $double->id])->pluck('additional')->implode(' ');

    expect($raw)->not->toContain('eyJpdiI6')
        ->and($plain->fresh()->additional['attribute'])->toBe('password')
        ->and($plain->fresh()->additional['old'])->toBe(['value' => null, 'label' => 'verborgen'])
        ->and($other->fresh()->additional['new']['value'])->toBe('password');
});
