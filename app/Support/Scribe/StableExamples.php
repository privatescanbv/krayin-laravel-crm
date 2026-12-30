<?php

namespace App\Support\Scribe;

use Knuckles\Camel\Extraction\ExtractedEndpointData;
use Knuckles\Camel\Extraction\Parameter;
use Knuckles\Scribe\Extracting\FindsFormRequestForMethod;
use Knuckles\Scribe\Extracting\Strategies\Strategy;
use Throwable;

/**
 * Last strategy of the parameter stages (ticket #792): makes the generated contract the same on every run and keeps
 * the examples fictitious, so CI can fail on drift (`api-contract:generate` + `git diff --exit-code storage/app/scribe`).
 *
 * - Scribe derives examples of date rules from the current time (`date(..., time())`); those become a fixed moment.
 * - Faker URLs point to real looking domains; those get the reserved host `www.example.com`.
 * - Enum and boolean examples without a given example are picked at random by Scribe (not seedable); those become the
 *   first allowed value and `true`. A given example (docblock tag or `bodyParameters()`/`queryParameters()`) stays.
 *
 * Settings: `stage` is `urlParameters`, `queryParameters` or `bodyParameters`.
 */
class StableExamples extends Strategy
{
    use FindsFormRequestForMethod;

    /** The fixed moment for date examples: 15 January 2027 10:30:00 UTC. */
    public const FIXED_TIMESTAMP = 1800009000;

    /** Seconds back from now in which a date example counts as "derived from the current time". */
    private const WINDOW_SECONDS = 120;

    private const DATE_FORMATS = [
        'Y-m-d\TH:i:s', 'Y-m-d H:i:s', 'Y-m-d', 'Y-m-d H:i', 'Y-m-d\TH:i', 'Y-m-d\TH:i:sP', 'Y-m-d\TH:i:s.v\Z',
        'H:i:s', 'H:i', 'd-m-Y', 'd-m-Y H:i',
    ];

    public function __invoke(ExtractedEndpointData $endpointData, array $settings = []): ?array
    {
        $stage = $settings['stage'] ?? 'bodyParameters';
        $given = $this->givenExamples($endpointData, $stage);

        foreach ($endpointData->{$stage} as $name => $parameter) {
            $key = self::normalizedName((string) $name);

            if (array_key_exists($key, $given)) {
                // Scribe can replace a given example of an array by a random pick of its items' rule; the given one wins.
                $parameter->example = $given[$key];
            } elseif (! $parameter->exampleWasSpecified) {
                $parameter->example = self::fixedChoice($parameter);
            }

            $parameter->example = self::stable($parameter->example);
        }

        return null;
    }

    public static function stable(mixed $value): mixed
    {
        if (is_array($value)) {
            return array_map(self::stable(...), $value);
        }

        if (! is_string($value) || $value === '') {
            return $value;
        }

        return self::fictitiousUrl(self::fixedDate($value));
    }

    private static function normalizedName(string $name): string
    {
        return str_replace(['.*', '[]'], '', $name);
    }

    private static function fixedChoice(Parameter $parameter): mixed
    {
        $example = $parameter->example;

        if ($parameter->enumValues !== []) {
            $first = array_values($parameter->enumValues)[0];

            return is_array($example) ? array_map(fn () => $first, $example) : $first;
        }

        return is_bool($example) ? true : $example;
    }

    private static function fixedDate(string $value): string
    {
        if (! ctype_digit($value[0])) {
            return $value;
        }

        $now = time();

        foreach (self::DATE_FORMATS as $format) {
            for ($second = $now; $second >= $now - self::WINDOW_SECONDS; $second--) {
                if (date($format, $second) === $value) {
                    return date($format, self::FIXED_TIMESTAMP);
                }
            }
        }

        return $value;
    }

    private static function fictitiousUrl(string $value): string
    {
        if (! preg_match('#^https?://#i', $value) || filter_var($value, FILTER_VALIDATE_URL) === false) {
            return $value;
        }

        $host = (string) parse_url($value, PHP_URL_HOST);

        if ($host === 'localhost' || preg_match('/(^|\.)example(\.(com|org|net|nl))?$|\.(test|invalid|example)$/i', $host)) {
            return $value;
        }

        return (string) preg_replace('#^(https?://)[^/:]+#i', '$1www.example.com', $value);
    }

    /**
     * The examples given in the FormRequest docs (`bodyParameters()` or `queryParameters()`), by normalized name. An
     * example for `items.*` is one item, so it is wrapped like Scribe does.
     *
     * @return array<string, mixed>
     */
    private function givenExamples(ExtractedEndpointData $endpointData, string $stage): array
    {
        $formRequest = $endpointData->method !== null ? $this->getFormRequestReflectionClass($endpointData->method) : null;

        if ($formRequest === null || ! $formRequest->hasMethod($stage)) {
            return [];
        }

        try {
            $docs = $formRequest->newInstance()->{$stage}();
        } catch (Throwable) {
            return [];
        }

        return collect(is_array($docs) ? $docs : [])
            ->filter(fn ($doc) => is_array($doc) && array_key_exists('example', $doc))
            ->mapWithKeys(fn (array $doc, $name) => [
                self::normalizedName((string) $name) => str_ends_with((string) $name, '.*') ? [$doc['example']] : $doc['example'],
            ])
            ->all();
    }
}
