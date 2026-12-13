<?php

use App\Models\Collection;
use App\Models\TestCase;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

const SCRIPT_RUN_BODY = "from selenium import webdriver\n\ndef login_berhasil(driver):\n    pass\n";

function scriptRunTestCase(User $user, string $scriptStatus = 'completed'): TestCase
{
    $testCase = Collection::factory()->for($user)->create()->testCases()->create([
        'name' => 'Login saya',
        'user_story' => 'Sebagai pengguna, saya ingin masuk.',
        'status' => 'completed',
    ]);
    $output = $testCase->llmOutput()->create(['output' => '{}']);
    $output->generatedScript()->create([
        'content' => SCRIPT_RUN_BODY,
        'status' => $scriptStatus,
    ]);

    return $testCase;
}

function fakeOkRun(array $dataOverrides = []): void
{
    Http::preventStrayRequests();
    Http::fake(['*/v1/run' => Http::response([
        'status' => 'ok',
        'data' => array_merge([
            'status' => 'failed',
            'scenarios' => [
                ['index' => 1, 'status' => 'PASS', 'detail' => ''],
                ['index' => 2, 'status' => 'FAIL', 'detail' => "assert_text expected 'OK'"],
            ],
            'passed' => 1,
            'failed' => 1,
            'output' => "[ATLAS] scenario 1: PASS\n[ATLAS] scenario 2: FAIL x\n[ATLAS] result: 1 passed, 1 failed\n",
            'timed_out' => false,
            'exit_code' => 1,
        ], $dataOverrides),
    ], 200)]);
}

// #89 - Run generated script
describe('run generated script', function () {
    test('owner runs a completed script and the result is persisted', function () {
        $user = User::factory()->create();
        $testCase = scriptRunTestCase($user);
        $testCase->authProfile()->create([
            'login_url' => 'https://app.example.com/login',
            'credentials' => ['id:email' => 'qa@example.test'],
        ]);
        fakeOkRun();

        $response = $this->actingAs($user)
            ->post(route('test-cases.script.run', $testCase));

        $response->assertRedirect(route('console', [
            'test_case' => $testCase->getKey(),
            'collection' => $testCase->collection_id,
            'tab' => 'script',
        ]));
        $response->assertSessionHas('status', 'Run finished: 1 passed, 1 failed.');
        $script = $testCase->fresh()->generatedScript;
        expect($script->run_status->value)->toBe('failed')
            ->and($script->run_results)->toHaveCount(2)
            ->and($script->run_results[1]['status'])->toBe('FAIL')
            ->and($script->run_output)->toContain('[ATLAS]')
            ->and($script->run_output)->not->toContain('qa@example.test')
            ->and($script->ran_at)->not->toBeNull();
        Http::assertSent(fn ($request) => $request['script'] === SCRIPT_RUN_BODY
            && $request['credentials'] === ['id:email' => 'qa@example.test']
            && $request->hasHeader('X-Service-Key'));
    });

    test('guest is redirected to login and nothing is sent', function () {
        $testCase = scriptRunTestCase(User::factory()->create());
        Http::preventStrayRequests();

        $this->post(route('test-cases.script.run', $testCase))
            ->assertRedirect(route('login'));

        Http::assertNothingSent();
    });

    test('another user cannot run the script', function () {
        $testCase = scriptRunTestCase(User::factory()->create());
        Http::preventStrayRequests();

        $this->actingAs(User::factory()->create())
            ->post(route('test-cases.script.run', $testCase))
            ->assertForbidden();

        Http::assertNothingSent();
    });

    test('running without a script is 404', function () {
        $user = User::factory()->create();
        $testCase = Collection::factory()->for($user)->create()->testCases()->create([
            'name' => 'Tanpa skrip',
            'user_story' => 'Sebagai pengguna, saya ingin masuk.',
        ]);
        Http::preventStrayRequests();

        $this->actingAs($user)
            ->post(route('test-cases.script.run', $testCase))
            ->assertNotFound();

        Http::assertNothingSent();
    });

    test('running a non-completed script is 404', function () {
        $user = User::factory()->create();
        $testCase = scriptRunTestCase($user, 'failed');
        Http::preventStrayRequests();

        $this->actingAs($user)
            ->post(route('test-cases.script.run', $testCase))
            ->assertNotFound();

        Http::assertNothingSent();
    });

    test('a service failure keeps the previous run and shows copy', function () {
        $user = User::factory()->create();
        $testCase = scriptRunTestCase($user);
        $testCase->generatedScript->update([
            'run_status' => 'passed',
            'run_results' => [['index' => 1, 'status' => 'PASS', 'detail' => '']],
            'run_output' => 'old output',
            'ran_at' => now(),
        ]);
        Http::preventStrayRequests();
        Http::fake(['*/v1/run' => Http::response([
            'status' => 'error',
            'data' => null,
            'error' => ['code' => 'internal_error', 'message' => 'boom'],
        ], 502)]);

        $response = $this->actingAs($user)
            ->post(route('test-cases.script.run', $testCase));

        $response->assertRedirect(route('console', [
            'test_case' => $testCase->getKey(),
            'collection' => $testCase->collection_id,
            'tab' => 'script',
        ]));
        $response->assertSessionHasErrors([
            'run' => 'Test generation failed because the service is unavailable.',
        ]);
        $script = $testCase->fresh()->generatedScript;
        expect($script->run_status->value)->toBe('passed')
            ->and($script->run_output)->toBe('old output');
    });

    test('regenerating clears the previous run', function () {
        $user = User::factory()->create();
        $testCase = scriptRunTestCase($user);
        $scenario = $testCase->scenarios()->create([
            'name' => 'Login berhasil',
            'scenario_url' => 'https://app.example.com/login',
        ]);
        $testCase->generatedScript->update([
            'run_status' => 'failed',
            'run_results' => [['index' => 1, 'status' => 'FAIL', 'detail' => 'x']],
            'run_output' => 'stale',
            'ran_at' => now(),
        ]);
        Http::preventStrayRequests();
        Http::fake(['*/v1/generate' => Http::response([
            'status' => 'ok',
            'data' => [
                'scenarios' => [['scenario' => 'Login berhasil', 'steps' => []]],
                'script' => "from selenium import webdriver\n",
            ],
            'meta' => ['attempts' => 1, 'dom_source' => 'live', 'warnings' => [], 'model' => 'm', 'prompt_version' => 'v1'],
        ], 200)]);

        $this->actingAs($user)
            ->post(route('test-cases.scenario-urls.generate', $testCase), [
                'scenarios' => [[
                    'scenario_id' => $scenario->getKey(),
                    'scenario_url' => 'https://app.example.com/login',
                ]],
            ])
            ->assertRedirect(route('console', [
                'test_case' => $testCase->getKey(),
                'collection' => $testCase->collection_id,
                'tab' => 'script',
            ]));

        $script = $testCase->fresh()->generatedScript;
        expect($script->content)->toBe("from selenium import webdriver\n")
            ->and($script->run_status)->toBeNull()
            ->and($script->run_results)->toBeNull()
            ->and($script->run_output)->toBeNull()
            ->and($script->ran_at)->toBeNull();
    });

    test('console shows the persisted run and escapes its output', function () {
        $user = User::factory()->create();
        $testCase = scriptRunTestCase($user);
        $testCase->generatedScript->update([
            'run_status' => 'failed',
            'run_results' => [
                ['index' => 1, 'status' => 'PASS', 'detail' => ''],
                ['index' => 2, 'status' => 'FAIL', 'detail' => "assert_text expected 'OK'"],
            ],
            'run_output' => '<b>[ATLAS] scenario 1: PASS</b>',
            'ran_at' => now(),
        ]);

        $response = $this->actingAs($user)
            ->get(route('console', ['test_case' => $testCase->getKey()]))
            ->assertOk();

        $response->assertSee('Last run')
            ->assertSee('Scenario 1:')
            ->assertSee('Scenario 2:')
            ->assertSee("assert_text expected 'OK'")
            ->assertSee('&lt;b&gt;', false)
            ->assertDontSee('<b>[ATLAS]', false)
            ->assertSee('Run Test');
    });

    test('run button is hidden for a non-completed script', function () {
        $user = User::factory()->create();
        $testCase = scriptRunTestCase($user, 'failed');

        $this->actingAs($user)
            ->get(route('console', ['test_case' => $testCase->getKey()]))
            ->assertOk()
            ->assertDontSee('Run Test');
    });

    test('test history shows the run state beside the generated status', function () {
        $user = User::factory()->create();
        $testCase = scriptRunTestCase($user);
        $testCase->generatedScript->update([
            'run_status' => 'passed',
            'ran_at' => now(),
        ]);

        $this->actingAs($user)
            ->get(route('profile'))
            ->assertOk()
            ->assertSee('Completed')
            ->assertSee('Last run: Passed');
    });
});
