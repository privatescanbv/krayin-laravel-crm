<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Arr;

/**
 * Masks secrets (passwords, tokens, API keys, cookies) before request data goes to a log. The key and header
 * lists live in config/api-http-log.php and apply to every log that includes request data.
 */
class LogRedactor
{
    public const REDACTED = '[REDACTED]';

    /**
     * @param  array<string, list<string|null>>  $headers
     * @return array<string, list<string|null>>
     */
    public static function headers(array $headers): array
    {
        $redact = array_map('strtolower', config('api-http-log.redact_headers', []));

        $out = [];
        foreach ($headers as $name => $values) {
            $out[$name] = in_array(strtolower((string) $name), $redact, true) ? [self::REDACTED] : $values;
        }

        return $out;
    }

    /**
     * Replaces the value of every configured key, also nested ones.
     *
     * @param  array<array-key, mixed>  $data
     * @param  list<string>  $extraKeys  Keys that are only sensitive in this context (e.g. per route).
     * @return array<array-key, mixed>
     */
    public static function input(array $data, array $extraKeys = []): array
    {
        $keys = array_map('strtolower', array_merge(config('api-http-log.redact_input_keys', []), $extraKeys));

        $flat = Arr::dot($data);
        foreach (array_keys($flat) as $key) {
            foreach (explode('.', (string) $key) as $segment) {
                if (in_array(strtolower($segment), $keys, true)) {
                    $flat[$key] = self::REDACTED;
                    break;
                }
            }
        }

        return Arr::undot($flat);
    }

    /**
     * Full URL with the query string values of configured keys masked (e.g. tokens and signatures).
     */
    public static function url(Request $request): string
    {
        $query = $request->query->all();

        if ($query === []) {
            return $request->url();
        }

        return $request->url().'?'.Arr::query(self::input($query));
    }
}
