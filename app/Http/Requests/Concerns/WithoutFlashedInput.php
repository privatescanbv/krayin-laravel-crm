<?php

namespace App\Http\Requests\Concerns;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Een validatiefout bij een gewoon (niet-JSON) formulier zet de invoer niet in de sessie (`old()`).
 *
 * Standaard flasht Laravel alle invoer behalve de globale `dontFlash`-lijst. Voor verzoeken waarvan de invoer
 * (ongeldige) gevoelige of ongevalideerde waarden kan bevatten, gaat alleen de foutmelding mee terug; het scherm
 * toont daarna de opgeslagen waarden. JSON-verzoeken krijgen de gewone 422 zonder invoer.
 */
trait WithoutFlashedInput
{
    protected function failedValidation(Validator $validator): void
    {
        $response = $this->expectsJson()
            ? null
            : redirect()->to($this->getRedirectUrl())->withErrors($validator->errors(), $this->errorBag);

        throw (new ValidationException($validator, $response))->errorBag($this->errorBag);
    }
}
