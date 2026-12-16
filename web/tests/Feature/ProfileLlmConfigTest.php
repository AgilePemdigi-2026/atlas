<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

// F21 - BYOK profile storage and settings form

test('llm config round-trips through the encrypted cast', function () {
    $user = User::factory()->withLlmConfig()->create();

    expect($user->fresh()->llm_api_key)->toBe('user-key')
        ->and($user->fresh()->llmConfig())->toBe([
            'api_key' => 'user-key',
            'model' => 'user-model',
            'base_url' => 'https://provider.example/v1',
        ]);
});

test('llm api key is ciphertext at rest and hidden from serialization', function () {
    $user = User::factory()->withLlmConfig()->create();

    $raw = DB::table('users')->where('user_id', $user->user_id)->value('llm_api_key');

    expect($raw)->not->toBe('user-key')
        ->and($raw)->not->toContain('user-key')
        ->and(array_key_exists('llm_api_key', $user->fresh()->toArray()))->toBeFalse()
        ->and(str_contains($user->fresh()->toJson(), 'user-key'))->toBeFalse();
});

test('llmConfig is null without a saved key', function () {
    $user = User::factory()->create();

    expect($user->fresh()->llmConfig())->toBeNull();
});

test('saving llm config persists fields and redirects with status', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->patch(route('profile.llm.update'), [
            'llm_api_key' => 'user-key',
            'llm_model' => 'user-model',
            'llm_base_url' => 'https://provider.example/v1',
        ])
        ->assertRedirect(route('profile'))
        ->assertSessionHas('status', 'LLM configuration saved.');

    expect($user->fresh()->llmConfig())->toBe([
        'api_key' => 'user-key',
        'model' => 'user-model',
        'base_url' => 'https://provider.example/v1',
    ]);
});

test('a blank key keeps the saved key', function () {
    $user = User::factory()->withLlmConfig()->create();

    $this->actingAs($user)
        ->patch(route('profile.llm.update'), [
            'llm_api_key' => '',
            'llm_model' => 'other-model',
            'llm_base_url' => 'https://other.example/v1',
        ])
        ->assertRedirect(route('profile'));

    expect($user->fresh()->llm_api_key)->toBe('user-key')
        ->and($user->fresh()->llm_model)->toBe('other-model');
});

test('a blank key with no saved key is an error', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->patch(route('profile.llm.update'), [
            'llm_api_key' => '',
            'llm_model' => 'some-model',
        ])
        ->assertSessionHasErrors('llm_api_key');
});

test('an effective key without a model is an error', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->patch(route('profile.llm.update'), [
            'llm_api_key' => 'user-key',
            'llm_model' => '',
        ])
        ->assertSessionHasErrors('llm_model');
});

test('an invalid base url is rejected', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->patch(route('profile.llm.update'), [
            'llm_api_key' => 'user-key',
            'llm_model' => 'user-model',
            'llm_base_url' => 'http://example.com/v1',
        ])
        ->assertSessionHasErrors('llm_base_url');

    $this->actingAs($user)
        ->patch(route('profile.llm.update'), [
            'llm_api_key' => 'user-key',
            'llm_model' => 'user-model',
            'llm_base_url' => 'https://user:pass@provider.example/v1',
        ])
        ->assertSessionHasErrors('llm_base_url');
});

test('a loopback http base url is accepted', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->patch(route('profile.llm.update'), [
            'llm_api_key' => 'user-key',
            'llm_model' => 'local-model',
            'llm_base_url' => 'http://localhost:11434/v1',
        ])
        ->assertRedirect(route('profile'));

    expect($user->fresh()->llm_base_url)->toBe('http://localhost:11434/v1');
});

test('clearing removes the saved config', function () {
    $user = User::factory()->withLlmConfig()->create();

    $this->actingAs($user)
        ->patch(route('profile.llm.update'), [
            'llm_clear' => '1',
            'llm_api_key' => '',
            'llm_model' => '',
            'llm_base_url' => '',
        ])
        ->assertRedirect(route('profile'));

    expect($user->fresh()->llmConfig())->toBeNull()
        ->and($user->fresh()->llm_model)->toBeNull()
        ->and($user->fresh()->llm_base_url)->toBeNull();
});

test('guest cannot update llm config', function () {
    $this->patch(route('profile.llm.update'), [
        'llm_api_key' => 'user-key',
        'llm_model' => 'user-model',
    ])->assertRedirect(route('login'));
});

test('profile hides the saved key and shows the saved state', function () {
    $user = User::factory()->withLlmConfig()->create();

    $this->actingAs($user)
        ->get(route('profile'))
        ->assertOk()
        ->assertSee('API key saved.')
        ->assertDontSee('user-key');
});

test('test connection uses the saved key when the form key is blank', function () {
    $user = User::factory()->withLlmConfig()->create();
    Http::preventStrayRequests();
    Http::fake(['*/v1/llm-test' => Http::response([
        'status' => 'ok',
        'data' => ['model' => 'user-model'],
        'meta' => ['model' => 'user-model'],
    ], 200)]);

    $response = $this->actingAs($user)
        ->postJson(route('profile.llm.test'), [
            'llm_api_key' => '',
            'llm_model' => 'user-model',
            'llm_base_url' => 'https://provider.example/v1',
        ]);

    $response->assertOk()->assertJson(['ok' => true]);
    Http::assertSent(fn ($request) => $request['llm_config']['api_key'] === 'user-key');
});

test('test connection without any key fails with 422', function () {
    $user = User::factory()->create();
    Http::preventStrayRequests();

    $this->actingAs($user)
        ->postJson(route('profile.llm.test'), [
            'llm_api_key' => '',
            'llm_model' => 'some-model',
        ])
        ->assertStatus(422)
        ->assertJson(['ok' => false]);

    Http::assertNothingSent();
});

test('guest cannot test llm config', function () {
    $this->post(route('profile.llm.test'), [
        'llm_api_key' => 'user-key',
        'llm_model' => 'user-model',
    ])->assertRedirect(route('login'));
});
