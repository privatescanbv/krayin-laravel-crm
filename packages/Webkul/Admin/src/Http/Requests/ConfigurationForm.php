<?php

namespace Webkul\Admin\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

class ConfigurationForm extends FormRequest
{
    /**
     * Only users with the configuration permission may change settings.
     *
     * @return bool
     */
    public function authorize()
    {
        return bouncer()->hasPermission('configuration');
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * The rules come from the server-side field definition (core_config). The `keys[]` the form posts only
     * say which fields are on the page; a client cannot weaken a rule by changing or leaving them out.
     *
     * @return array<string, string>
     */
    public function rules()
    {
        $rules = collect(request()->input('keys', []))->mapWithKeys(function ($item) {
            $data = json_decode($item, true);

            return collect($data['fields'] ?? [])->mapWithKeys(function ($field) use ($data) {
                $key = $data['key'].'.'.$field['name'];

                // Check delete key exist in the request
                if (! $this->has($key.'.delete')) {
                    return [$key => $this->ruleFor($key, $field['validation'] ?? null)];
                }

                return [];
            })->toArray();
        })->toArray();

        foreach (array_keys(Arr::dot($this->except(['_token', 'keys']))) as $key) {
            if (! isset($rules[$key]) && core()->getConfigField($key) !== null && ! $this->has($key.'.delete')) {
                $rules[$key] = $this->ruleFor($key, null);
            }
        }

        return $rules;
    }

    /**
     * Field titles in the validation messages, so the message names the field.
     *
     * @return array<string, string>
     */
    public function attributes()
    {
        return collect($this->rules())
            ->keys()
            ->mapWithKeys(fn (string $key) => [$key => trans(core()->getConfigField($key)['title'] ?? $key)])
            ->all();
    }

    private function ruleFor(string $key, ?string $clientValidation): string
    {
        $serverField = core()->getConfigField($key);
        $validation = $serverField !== null ? ($serverField['validation'] ?? null) : $clientValidation;

        if (! $validation) {
            return 'nullable';
        }

        return Str::contains($validation, ['required', 'nullable']) ? $validation : 'nullable|'.$validation;
    }
}
