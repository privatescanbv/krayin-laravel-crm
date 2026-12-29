<?php

use App\Models\DocumentType;
use Illuminate\Support\Facades\DB;
use Webkul\Installer\Http\Middleware\CanInstall;

/*
 * Ticket PatientPortaal 20: "Verslagen" gets the system key `report`, so the sale timeline recognises a report by key.
 */

function reportKeyMigration(): object
{
    return require database_path('migrations/2026_12_29_110000_add_report_key_to_document_types.php');
}

it('gives the existing Verslagen row the key report and leaves id, name and flags unchanged', function () {
    DB::table('document_types')->where('name', 'Verslagen')->update(['key' => null, 'show_in_clinic_portal' => false, 'show_in_patient_portal' => true]);
    $before = DB::table('document_types')->where('name', 'Verslagen')->first();

    reportKeyMigration()->up();

    $after = DB::table('document_types')->where('name', 'Verslagen')->first();
    expect($after->key)->toBe(DocumentType::KEY_REPORT)
        ->and($after->id)->toBe($before->id)
        ->and((bool) $after->show_in_clinic_portal)->toBeFalse()
        ->and((bool) $after->show_in_patient_portal)->toBeTrue()
        ->and(DB::table('document_types')->where('name', 'Verslagen')->count())->toBe(1);
});

it('creates Verslagen with both portal flags on when the row is missing', function () {
    DB::table('document_types')->where('name', 'Verslagen')->delete();

    reportKeyMigration()->up();

    $created = DocumentType::findByKey(DocumentType::KEY_REPORT);
    expect($created->name)->toBe('Verslagen')
        ->and($created->show_in_clinic_portal)->toBeTrue()
        ->and($created->show_in_patient_portal)->toBeTrue();
});

it('runs twice without a second row and clears only the key on down', function () {
    reportKeyMigration()->up();
    $id = DocumentType::idForKey(DocumentType::KEY_REPORT);
    expect(DB::table('document_types')->where('name', 'Verslagen')->count())->toBe(1);

    reportKeyMigration()->down();

    expect(DocumentType::findByKey(DocumentType::KEY_REPORT))->toBeNull()
        ->and(DocumentType::find($id)->name)->toBe('Verslagen');
});

it('no longer lets an admin delete Verslagen', function () {
    test()->withoutMiddleware(CanInstall::class);
    $this->actingAs(makeUser(), 'user');
    $report = DocumentType::findByKey(DocumentType::KEY_REPORT);

    expect($report->isSystemType())->toBeTrue();
    $this->deleteJson(route('admin.settings.document_types.delete', ['id' => $report->id]))->assertStatus(400);
    $this->assertDatabaseHas('document_types', ['id' => $report->id, 'key' => DocumentType::KEY_REPORT]);
});
