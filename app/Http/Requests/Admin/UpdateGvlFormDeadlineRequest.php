<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Concerns\WithoutFlashedInput;
use App\Models\Anamnesis;
use App\Services\Anamnesis\FormDeadline;
use Illuminate\Foundation\Http\FormRequest;

/**
 * "Invullen vóór" van één formulier (#732): een lokale kalenderdatum, of leeg om de deadline te wissen.
 * Alleen met wijzigrecht op het dossier waar het formulier bij hoort (order, sales, lead of persoon), binnen de
 * gebruikers- of groepsscope van de medewerker. Ongeldige invoer komt niet in de sessie.
 */
class UpdateGvlFormDeadlineRequest extends FormRequest
{
    use WithoutFlashedInput;

    public function authorize(): bool
    {
        $anamnesis = Anamnesis::findOrFail($this->route('id'));

        return app(FormDeadline::class)->mayEdit($anamnesis);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'deadline' => ['present', 'nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:2099-12-31'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'deadline.present'         => 'Geef een datum op of laat het veld leeg.',
            'deadline.date_format'     => 'Vul een geldige datum in.',
            'deadline.after_or_equal'  => 'Vul een datum vanaf 01-01-2000 in.',
            'deadline.before_or_equal' => 'Vul een datum tot en met 31-12-2099 in.',
        ];
    }
}
