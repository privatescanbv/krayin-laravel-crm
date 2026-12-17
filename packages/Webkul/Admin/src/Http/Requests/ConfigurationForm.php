<?php

namespace Webkul\Admin\Http\Requests;

use App\Http\Requests\Concerns\WithoutFlashedInput;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

/**
 * Saving the configuration page.
 *
 * Only fields that exist in the server-side definition (core_config) are accepted, each with the shape and
 * validation of that definition. Unknown fields, nested values under a scalar field and `delete` markers on
 * fields that are not a file or image are refused with a field message, so nothing is partially saved. Names with a
 * literal dot or wildcard are refused as well, and what is stored comes from the validated data only.
 * The posted `keys[]` can only add rules (for fields on the page that were not posted), never weaken them.
 * Invalid input is not flashed to the session: the page may hold passwords and API keys.
 */
class ConfigurationForm extends FormRequest
{
    use WithoutFlashedInput;

    /**
     * Inputs of the form itself, not configuration fields.
     */
    private const FORM_INPUTS = ['_token', '_method', 'keys'];

    private const FILE_TYPES = ['image', 'file'];

    /**
     * @var array{fields: array<string, mixed>, refused: array<string, string>}|null
     */
    private ?array $inspected = null;

    /**
     * Only users with the configuration permission may change settings.
     */
    public function authorize(): bool
    {
        return bouncer()->hasPermission('configuration');
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, string>
     */
    public function rules(): array
    {
        $rules = [];

        foreach ($this->inspect()['fields'] as $key => $value) {
            if (! $this->isDelete($value)) {
                $rules[$key] = $this->ruleFor($key);
            }
        }

        // Fields shown on the page but not posted (e.g. a required field left out) still get their server rule.
        foreach ((array) $this->input('keys', []) as $item) {
            $data = is_string($item) ? json_decode($item, true) : null;

            foreach ((array) ($data['fields'] ?? []) as $field) {
                $key = ($data['key'] ?? '').'.'.($field['name'] ?? '');

                if (! array_key_exists($key, $rules)
                    && ! array_key_exists($key, $this->inspect()['fields'])
                    && core()->getConfigField($key) !== null) {
                    $rules[$key] = $this->ruleFor($key);
                }
            }
        }

        return $rules;
    }

    /**
     * Field titles in the validation messages, so the message names the field.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return collect($this->rules())
            ->keys()
            ->mapWithKeys(fn (string $key) => [$key => trans(core()->getConfigField($key)['title'] ?? $key)])
            ->all();
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            foreach ($this->inspect()['refused'] as $key => $message) {
                $validator->errors()->add($key, $message);
            }
        });
    }

    /**
     * The validated configuration values, nested like the form posts them. An empty value is stored as an empty
     * string (core_config.value is NOT NULL); for a deadline that means "no deadline".
     *
     * @return array<string, mixed>
     */
    public function configurationData(): array
    {
        $validated = $this->validated();
        $values = [];

        foreach ($this->inspect()['fields'] as $key => $value) {
            // A delete marker has no rule; its shape (['delete' => scalar] on a file field) was checked in walk().
            $values[$key] = $this->isDelete($value) ? $value : (Arr::get($validated, $key) ?? '');
        }

        return Arr::undot($values);
    }

    /**
     * Splits the posted input into known configuration fields and refused keys (with their message).
     *
     * @return array{fields: array<string, mixed>, refused: array<string, string>}
     */
    private function inspect(): array
    {
        if ($this->inspected === null) {
            $this->inspected = ['fields' => [], 'refused' => []];

            $this->walk(Arr::except($this->all(), self::FORM_INPUTS), '');
        }

        return $this->inspected;
    }

    /**
     * @param  array<mixed>  $input
     */
    private function walk(array $input, string $prefix): void
    {
        foreach ($input as $name => $value) {
            $key = $prefix === '' ? (string) $name : $prefix.'.'.$name;

            // The form posts nested names only. A literal dot or wildcard in a name would make the stored key differ
            // from the structure the validator checks (`a.b` as one key versus a → b).
            if (! $this->isPlainSegment((string) $name)) {
                $this->inspected['refused'][$key] = 'Dit veld bestaat niet in de configuratie.';

                continue;
            }

            $field = core()->getConfigField($key);

            if ($field !== null) {
                if ($this->hasValidShape($field, $value)) {
                    $this->inspected['fields'][$key] = $value;
                } else {
                    $this->inspected['refused'][$key] = 'Deze waarde kan voor dit veld niet worden opgeslagen.';
                }

                continue;
            }

            if (is_array($value) && $value !== []) {
                $this->walk($value, $key);

                continue;
            }

            $this->inspected['refused'][$key] = 'Dit veld bestaat niet in de configuratie.';
        }
    }

    /**
     * @param  array<string, mixed>  $field
     */
    private function hasValidShape(array $field, mixed $value): bool
    {
        $type = $field['type'] ?? 'text';

        if (in_array($type, self::FILE_TYPES, true)) {
            if ($value instanceof UploadedFile || $value === null || is_scalar($value)) {
                return true;
            }

            return is_array($value) && array_keys($value) === ['delete'] && is_scalar($value['delete']);
        }

        if ($type === 'multiselect') {
            return $value === null || (is_array($value) && array_is_list($value) && collect($value)->every(fn ($item) => is_scalar($item)));
        }

        return $value === null || is_scalar($value);
    }

    private function isPlainSegment(string $name): bool
    {
        return $name !== '' && ! str_contains($name, '.') && ! str_contains($name, '*');
    }

    private function isDelete(mixed $value): bool
    {
        return is_array($value) && array_key_exists('delete', $value);
    }

    private function ruleFor(string $key): string
    {
        $validation = core()->getConfigField($key)['validation'] ?? null;

        if (! $validation) {
            return 'nullable';
        }

        return Str::contains($validation, ['required', 'nullable']) ? $validation : 'nullable|'.$validation;
    }
}
