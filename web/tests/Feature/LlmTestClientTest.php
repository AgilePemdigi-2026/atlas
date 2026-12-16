<?php

use App\Services\Generator\ErrorCopy;
use App\Services\Generator\LlmTestClient;
use Illuminate\Support\Facades\Http;

// F21 - LlmTestClient

function sampleLlmTestClient(): LlmTestClient
{
    return new LlmTestClient('http://service.test', 'secret', 30);
}

test('a successful probe returns ok copy', function () {
    Http::preventStrayRequests();
    Http::fake(['service.test/v1/llm-test' => Http::response([
        'status' => 'ok',
        'data' => ['model' => 'user-model'],
        'meta' => ['model' => 'user-model'],
    ], 200)]);

    $result = sampleLlmTestClient()->test([
        'api_key' => 'user-key',
        'model' => 'user-model',
        'base_url' => 'https://provider.example/v1',
    ]);

    expect($result)->toBe(['ok' => true, 'copy' => 'Connection succeeded.']);

    Http::assertSent(fn ($request) => $request->hasHeader('X-Service-Key', 'secret')
        && $request['llm_config']['api_key'] === 'user-key'
        && $request['llm_config']['model'] === 'user-model');
});

test('an auth failure maps to provider copy', function () {
    Http::preventStrayRequests();
    Http::fake(['service.test/v1/llm-test' => Http::response([
        'status' => 'error',
        'data' => null,
        'meta' => ['model' => 'user-model'],
        'error' => ['code' => 'llm_auth_failed', 'message' => 'rejected'],
    ], 502)]);

    $result = sampleLlmTestClient()->test([
        'api_key' => 'bad-key',
        'model' => 'user-model',
        'base_url' => null,
    ]);

    expect($result['ok'])->toBeFalse()
        ->and($result['copy'])->toBe(ErrorCopy::for('llm_auth_failed', 502));
});

test('a connection failure maps to service copy', function () {
    Http::preventStrayRequests();
    Http::fake(['service.test/v1/llm-test' => Http::failedConnection()]);

    $result = sampleLlmTestClient()->test([
        'api_key' => 'user-key',
        'model' => 'user-model',
        'base_url' => null,
    ]);

    expect($result)->toBe([
        'ok' => false,
        'copy' => 'Test generation failed because the service is unavailable.',
    ]);
});

test('a null config never calls the service', function () {
    Http::preventStrayRequests();

    $result = sampleLlmTestClient()->test(null);

    expect($result['ok'])->toBeFalse();
    Http::assertNothingSent();
});
