<?php

namespace App\Services\Generator;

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
    public function run(string $script, array $credentials): GeneratorResult
    {
        try {
            $response = Http::withHeaders([
                'X-Service-Key' => $this->key,
                'Accept' => 'application/json',
            ])
                ->connectTimeout(10)
                ->timeout($this->timeout)
                ->post(
                    rtrim($this->url, '/').'/v1/run',
                    [
                        'script' => $script,
                        'credentials' => $credentials,
                    ]
                );
        } catch (ConnectionException $exception) {
            Log::error('ATLAS script-run connection failed', [
                'exception' => get_class($exception),
                'message' => $exception->getMessage(),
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
        $runStatus = $body['data']['status'] ?? null;

        $ok = $response->status() === 200
            && ($body['status'] ?? null) === 'ok'
            && is_string($runStatus)
            && $runStatus !== '';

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
}
