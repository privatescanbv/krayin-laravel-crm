<?php

use App\Casts\EncryptedString;
use App\Models\GvlFormAnswer;
use App\Support\EncryptedColumns;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Finder\Finder;
use Webkul\Contact\Models\Person;

/** Wissel de APP_KEY zoals het rotatiescript dat doet. */
function useNewAppKey(bool $keepPrevious): void
{
    config([
        'app.previous_keys' => $keepPrevious ? [config('app.key')] : [],
        'app.key'           => 'base64:'.base64_encode(random_bytes(32)),
    ]);
    app()->forgetInstance('encrypter');
    Crypt::clearResolvedInstance('encrypter');
}

function forgetPreviousAppKeys(): void
{
    config(['app.previous_keys' => []]);
    app()->forgetInstance('encrypter');
    Crypt::clearResolvedInstance('encrypter');
}

/** Rij zoals die er vóór de versleuteling stond. */
function personWithPlainBsn(): Person
{
    $person = Person::factory()->create();
    DB::table('persons')->where('id', $person->id)
        ->update(['national_identification_number' => '123456782', 'updated_at' => '2025-01-01 00:00:00']);

    return $person;
}

function storedBsn(Person $person): string
{
    return DB::table('persons')->where('id', $person->id)->value('national_identification_number');
}

test('a dry run changes nothing', function () {
    $person = personWithPlainBsn();

    $this->artisan('crm:encrypt-data', ['--dry-run' => true])->assertSuccessful();

    expect(storedBsn($person))->toBe('123456782');
});

test('plaintext is encrypted once without touching updated_at', function () {
    $person = personWithPlainBsn();

    $this->artisan('crm:encrypt-data')->assertSuccessful();
    $encrypted = storedBsn($person);
    $this->artisan('crm:encrypt-data')->assertSuccessful();

    expect($encrypted)->toStartWith(EncryptedString::ENCRYPTED_PREFIX)
        ->and(storedBsn($person))->toBe($encrypted)
        ->and($person->fresh()->national_identification_number)->toBe('123456782')
        ->and($person->fresh()->updated_at->toDateTimeString())->toBe('2025-01-01 00:00:00');
});

test('reencrypt moves every kind of value to the new key', function () {
    $person = Person::factory()->create(['national_identification_number' => '123456782', 'password' => 'geheim']);
    $answer = GvlFormAnswer::factory()->create(['answers' => ['step2_rookt' => 'ja']]);
    useNewAppKey(keepPrevious: true);

    $this->artisan('crm:encrypt-data', ['--reencrypt' => true])->assertSuccessful();
    forgetPreviousAppKeys();

    expect($person->fresh()->national_identification_number)->toBe('123456782')
        ->and($person->fresh()->getDecryptedPassword())->toBe('geheim')
        ->and($answer->fresh()->answers)->toBe(['step2_rookt' => 'ja']);
});

test('the report shows what still depends on a previous key', function () {
    Person::factory()->create(['national_identification_number' => '123456782']);
    useNewAppKey(keepPrevious: true);

    $this->artisan('crm:encrypt-data', ['--dry-run' => true])
        ->expectsTable(
            ['Kolom', 'Was leesbaar', 'Was versleuteld', 'Alleen oude sleutel', 'Geschreven', 'Mislukt'],
            [
                ['persons.national_identification_number', 0, 1, 1, 0, 0],
                ['persons.password', 0, 0, 0, 0, 0],
                ['leads.national_identification_number', 0, 0, 0, 0, 0],
                ['ai_summary_generations.raw_response', 0, 0, 0, 0, 0],
                ['gvl_form_answers.answers', 0, 0, 0, 0, 0],
            ],
        )
        ->assertSuccessful();
});

test('values no key can read are reported and left alone', function () {
    $person = Person::factory()->create(['national_identification_number' => '123456782']);
    $stored = storedBsn($person);
    useNewAppKey(keepPrevious: false);

    $this->artisan('crm:encrypt-data', ['--reencrypt' => true])
        ->expectsOutputToContain('Niet te ontsleutelen: persons.national_identification_number id '.$person->id)
        ->assertFailed();

    expect(storedBsn($person))->toBe($stored);
});

test('the migration encrypts plaintext and does not fail on values from another key', function () {
    $plain = personWithPlainBsn();
    $foreign = Person::factory()->create();
    $ciphertext = (new Encrypter(random_bytes(32), config('app.cipher')))->encryptString('1');
    DB::table('persons')->where('id', $foreign->id)->update(['national_identification_number' => $ciphertext]);

    ob_start();
    (require database_path('migrations/2026_12_01_110000_encrypt_existing_crm_data.php'))->up();
    ob_end_clean();

    expect(storedBsn($plain))->toStartWith(EncryptedString::ENCRYPTED_PREFIX)
        ->and(storedBsn($foreign))->toBe($ciphertext);
});

test('every encrypted model cast is covered by the encrypt command', function () {
    $found = [];
    $directories = [app_path('Models'), ...glob(base_path('packages/Webkul/*/src/Models'))];

    foreach (Finder::create()->files()->name('*.php')->in($directories) as $file) {
        preg_match('/^namespace (.+);/m', $file->getContents(), $namespace);
        $class = ($namespace[1] ?? '').'\\'.$file->getBasename('.php');

        if (! class_exists($class) || ! is_subclass_of($class, Model::class) || (new ReflectionClass($class))->isAbstract()) {
            continue;
        }

        $model = new $class;

        foreach ($model->getCasts() as $column => $cast) {
            if (str_contains(strtolower($cast), 'encrypted')) {
                $found[] = $model->getTable().'.'.$column;
            }
        }
    }

    $covered = collect(EncryptedColumns::COLUMNS)
        ->flatMap(fn (array $columns, string $table) => array_map(fn (string $column) => $table.'.'.$column, $columns));

    expect($found)->not->toBeEmpty()
        ->and(array_diff($found, $covered->all()))->toBe([]);
});
