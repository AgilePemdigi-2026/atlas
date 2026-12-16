<?php

namespace App\Services\Generator;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

final class LlmTestClient
{
    public function __construct(
        private readonly string $url,
        private readonly string $key,
        private readonly int $timeout,
    ) {}

    /**
     * Probe a user LLM config (F21) via POST /v1/llm-test.
     * Never logs the config; the key never leaves this call.
     *
     * @param  array{api_key: string, model: string|null, base_url: string|null}|null  $llmConfig
     * @return array{ok: bool, copy: string}
     */
    public function test(?array $llmConfig): array
    {
        if ($llmConfig === null) {
            return ['ok' => false, 'copy' => 'Enter an API key first.'];
        }

        try {
            $response = Http::withHeaders([
                'X-Service-Key' => $this->key,
                'Accept' => 'application/json',
            ])
                ->connectTimeout(5)
                ->timeout($this->timeout)
                ->post(rtrim($this->url, '/').'/v1/llm-test', ['llm_config' => $llmConfig]);
        } catch (ConnectionException) {
            return ['ok' => false, 'copy' => ErrorCopy::for('', 0)];
        }

        $body = $response->json();

        if ($response->status() === 200 && is_array($body) && ($body['status'] ?? null) === 'ok') {
            return ['ok' => true, 'copy' => 'Connection succeeded.'];
        }

        $code = is_array($body) ? ($body['error']['code'] ?? null) : null;

        return ['ok' => false, 'copy' => ErrorCopy::for(is_string($code) ? $code : '', $response->status())];
    }
}
