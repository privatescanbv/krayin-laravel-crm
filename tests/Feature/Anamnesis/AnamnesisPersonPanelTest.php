<?php

use App\Enums\FormStatus;
use App\Models\Anamnesis;
use App\Models\Order;
use App\Models\SalesLead;
use App\Services\Anamnesis\AnamnesisFormsOverviewBuilder;
use Illuminate\Support\Facades\Blade;
use Webkul\Contact\Models\Person;
use Webkul\Lead\Models\Lead;

function healthyAnamnesis(array $attributes = []): Anamnesis
{
    $answers = array_fill_keys([
        'metals', 'medications', 'glaucoma', 'claustrophobia', 'dormicum', 'heart_surgery', 'implant',
        'surgeries', 'hereditary_heart', 'hereditary_vascular', 'hereditary_tumors', 'allergies',
        'heart_problems', 'smoking', 'diabetes', 'infectious_disease', 'digestive_problems', 'active',
    ], false);

    // De factory vult toelichtingen willekeurig; hier standaard leeg.
    $notes = array_fill_keys(array_map(fn (string $field) => $field.'_notes', array_keys([...$answers, 'back_problems' => true])), null);
    unset($notes['claustrophobia_notes'], $notes['active_notes']);

    return Anamnesis::factory()->create([...$answers, ...$notes, 'back_problems' => true, 'comment_clinic' => null, ...$attributes]);
}

function renderPersonPanel(Anamnesis $anamnesis, Order $order, Person $person): string
{
    return Blade::render(
        '<x-adminc::anamnesis.person-panel :entity="$order" entityType="order" :person="$person" :anamnesis="$anamnesis" :overview="$overview" returnUrl="/terug" />',
        [
            'order'     => $order,
            'person'    => $person,
            'anamnesis' => $anamnesis,
            'overview'  => app(AnamnesisFormsOverviewBuilder::class)->buildForPerson($order, $person, 'order'),
        ],
    );
}

test('findings list the notable answers with their note, including the inverted back question', function () {
    $anamnesis = healthyAnamnesis([
        'metals'        => true,
        'metals_notes'  => ' Stent ',
        'back_problems' => false,
        'smoking_notes' => 'Gestopt',
    ]);

    expect($anamnesis->findings())->toBe([
        ['field' => 'metals', 'label' => 'Metaal', 'note' => 'Stent'],
        ['field' => 'back_problems', 'label' => 'Kan niet stil liggen', 'note' => ''],
    ]);
});

test('person panel shows the note of a finding without compiling it as Vue template', function () {
    $person = Person::factory()->create();
    $lead = Lead::factory()->create();
    $order = Order::factory()->create(['sales_lead_id' => SalesLead::factory()->create(['lead_id' => $lead->id])->id]);
    $anamnesis = healthyAnamnesis([
        'lead_id'       => $lead->id,
        'person_id'     => $person->id,
        'metals'        => true,
        'metals_notes'  => 'Schroef in {{ knie }}',
        'smoking_notes' => 'Gestopt in 2010',
    ]);

    expect(renderPersonPanel($anamnesis, $order, $person))
        ->toContain("v-tooltip='\"Schroef in {{ knie }}\"'")
        ->toMatch('/<dd[^>]*v-pre>Schroef in \{\{ knie \}\}<\/dd>/')
        ->not->toContain('Gestopt in 2010');
});

test('person panel only reports nothing found after a completed questionnaire', function (?FormStatus $status, string $expected, string $unexpected) {
    $person = Person::factory()->create();
    $lead = Lead::factory()->create();
    $order = Order::factory()->create(['sales_lead_id' => SalesLead::factory()->create(['lead_id' => $lead->id])->id]);
    $anamnesis = healthyAnamnesis(['lead_id' => $lead->id, 'person_id' => $person->id]);

    if ($status) {
        $anamnesis->gvlForms()->create(['gvl_form_id' => 'form-1', 'gvl_form_status' => $status]);
    }

    expect(renderPersonPanel($anamnesis, $order, $person))
        ->toContain($expected)
        ->not->toContain($unexpected);
})->with([
    'completed'        => [FormStatus::Completed, 'Niets gemeld', 'Niet bevestigd'],
    'not yet filled'   => [FormStatus::New, 'Niet bevestigd', 'Niets gemeld'],
    'no questionnaire' => [null, 'Niet bevestigd', 'Niets gemeld'],
]);
