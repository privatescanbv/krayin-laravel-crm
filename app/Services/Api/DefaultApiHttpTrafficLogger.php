<?php

namespace App\Services\Api;

use App\Contracts\Api\ApiHttpTrafficLogger;
use App\Support\LogRedactor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class DefaultApiHttpTrafficLogger implements ApiHttpTrafficLogger
{
    public function log(Request $request, Response $response, float $durationMs): void
    {
        if (! config('api-http-log.enabled', true)) {
            return;
        }

        try {
            $channel = config('api-http-log.channel', 'api_http');

            $context = [
                'request_id'       => $request->attributes->get('api_http_request_id', Str::uuid()->toString()),
                'method'           => $request->getMethod(),
                'path'             => '/'.$request->path(),
                'route'            => $request->route()?->getName(),
                'action'           => $request->route()?->getActionName(),
                'status'           => $response->getStatusCode(),
                'duration_ms'      => round($durationMs, 3),
                'ip'               => $request->ip(),
                'query'            => $this->redactArray($this->limitArrayDepth($request->query->all(), 5), $request),
                'request_headers'  => LogRedactor::headers($request->headers->all()),
                'request_body'     => $this->snippetRequestBody($request),
                'response_body'    => $this->snippetResponseBody($request, $response),
            ];

            if (config('api-http-log.log_response_headers', true)) {
                $context['response_headers'] = LogRedactor::headers($response->headers->all());
            }

            Log::channel($channel)->info('api_http', $context);
        } catch (Throwable $exception) {
            Log::error('Could not log request and response', ['exception' => $exception]);
        }
    }

    private function snippetRequestBody(Request $request): string|array
    {
        $max = (int) config('api-http-log.max_request_body_bytes', 8192);

        if ($request->isJson()) {
            $decoded = json_decode($request->getContent(), true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                return $this->truncateString(
                    json_encode($this->redactArray($decoded, $request), JSON_UNESCAPED_UNICODE),
                    $max
                );
            }
        }

        $raw = $request->getContent();
        // Form posts are logged from the parsed (redacted) fields, never from the raw body.
        if ($raw === '' || $raw === '0' || $request->request->all() !== []) {
            $merged = array_merge(
                $request->request->all(),
                $request->query->all()
            );
            if ($merged !== []) {
                return $this->truncateString(
                    json_encode($this->redactArray($merged, $request), JSON_UNESCAPED_UNICODE),
                    $max
                );
            }

            return '';
        }

        if (! is_string($raw)) {
            return '[non-text]';
        }

        if (! mb_check_encoding($raw, 'UTF-8')) {
            return '[binary]';
        }

        return $this->truncateString($raw, $max);
    }

    private function snippetResponseBody(Request $request, Response $response): string
    {
        $max = (int) config('api-http-log.max_response_body_bytes', 8192);

        $content = $response->getContent();
        if ($content === false || $content === '') {
            return '';
        }

        if (! is_string($content)) {
            return '[non-text]';
        }

        if (! mb_check_encoding($content, 'UTF-8')) {
            return '[binary]';
        }

        $ct = $response->headers->get('Content-Type', '');
        if (str_contains($ct, 'application/json')) {
            $decoded = json_decode($content, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                return $this->truncateString(
                    json_encode($this->redactArray($decoded, $request), JSON_UNESCAPED_UNICODE),
                    $max
                );
            }
        }

        return $this->truncateString($content, $max);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function redactArray(array $data, Request $request): array
    {
        // Route names contain dots, so not via a dotted config key.
        $routeKeys = config('api-http-log.redact_input_keys_by_route', [])[$request->route()?->getName() ?? ''] ?? [];

        return LogRedactor::input($data, $routeKeys);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function limitArrayDepth(array $data, int $maxKeys): array
    {
        if (count($data) <= $maxKeys) {
            return $data;
        }

        return array_slice($data, 0, $maxKeys, true) + ['__truncated' => true];
    }

    private function truncateString(string $value, int $maxBytes): string
    {
        if (strlen($value) <= $maxBytes) {
            return $value;
        }

        return substr($value, 0, $maxBytes).'…[truncated]';
    }
}
