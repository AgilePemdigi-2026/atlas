<?php

namespace App\Services\Generator;

use App\Enums\ScriptRunStatus;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

final class ScriptRunClient
{
    public function __construct(
        private readonly string $url,
        private readonly string $key,
        private readonly int $timeout,
    ) {}

    /**
     * One call to POST /v1/run with the stored script and its credentials.
     * Never logs the payload: credentials must not reach log files.
     *
     * @param  array<string, string>  $credentials  selector => value
     */
    public function run(string $script, array $credentials, string $runId): GeneratorResult
    {
        $payload = [
            'script' => $script,
            // (object) so an empty credential set encodes as {} not [].
            'credentials' => (object) $credentials,
            'run_id' => $runId,
        ];

        try {
            $response = Http::withHeaders([
                'X-Service-Key' => $this->key,
                'Accept' => 'application/json',
            ])
                ->connectTimeout(10)
                ->timeout($this->timeout)
                ->post(
                    rtrim($this->url, '/').'/v1/run',
                    $payload
                );
        } catch (ConnectionException $exception) {
            Log::error('ATLAS script-run connection failed', [
                'exception' => get_class($exception),
                'endpoint_host' => parse_url($this->url, PHP_URL_HOST),
            ]);

            return new GeneratorResult(
                ok: false,
                payload: null,
                error: null,
                // shortcut: shared generate copy, split when run errors get their own wording
                copy: ErrorCopy::for('', 0),
            );
        }

        return $this->interpret($response);
    }

    private function interpret(Response $response): GeneratorResult
    {
        $body = $response->json();

        $body = is_array($body)
            ? $body
            : ['detail' => $response->body()];

        $code = $body['error']['code'] ?? null;
        $ok = $response->status() === 200
            && ($body['status'] ?? null) === 'ok'
            && $this->hasValidRunData($body['data'] ?? null);

        if (! $ok) {
            Log::warning(
                'ATLAS script-run returned an unsuccessful response',
                [
                    'http_status' => $response->status(),
                    'error_code' => is_string($code) ? $code : null,
                    'response_status' => $body['status'] ?? null,
                    'has_data' => is_array($body['data'] ?? null),
                ]
            );
        }

        return new GeneratorResult(
            ok: $ok,
            payload: $ok ? $body : null,
            error: $ok ? null : $body,
            copy: $ok
                ? ''
                : ErrorCopy::for(
                    is_string($code) ? $code : '',
                    $response->status()
                ),
        );
    }

    private function hasValidRunData(mixed $data): bool
    {
        if (! is_array($data)
            || ! is_string($data['status'] ?? null)
            || ScriptRunStatus::tryFrom($data['status']) === null
            || ! is_string($data['output'] ?? null)
            || ! is_array($data['scenarios'] ?? null)
            || ! array_is_list($data['scenarios'])) {
            return false;
        }

        foreach ($data['scenarios'] as $scenario) {
            if (! is_array($scenario)
                || ! is_int($scenario['index'] ?? null)
                || ! in_array($scenario['status'] ?? null, ['PASS', 'FAIL', 'ERROR'], true)
                || ! is_string($scenario['detail'] ?? null)) {
                return false;
            }
        }

        return true;
    }
}
