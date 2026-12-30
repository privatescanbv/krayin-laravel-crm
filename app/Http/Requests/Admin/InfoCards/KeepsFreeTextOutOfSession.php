<?php

namespace App\Http\Requests\Admin\InfoCards;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * Description and content of an info card are free text (stored encrypted): after a validation error they are not
 * flashed into the session as old input; the other fields are.
 */
trait KeepsFreeTextOutOfSession
{
    public const FREE_TEXT_FIELDS = ['description', 'content'];

    protected function failedValidation(Validator $validator): void
    {
        if ($this->expectsJson()) {
            parent::failedValidation($validator);
        }

        throw new HttpResponseException(
            redirect($this->getRedirectUrl())
                ->withErrors($validator, $this->errorBag)
                ->withInput($this->except(self::FREE_TEXT_FIELDS))
        );
    }
}
