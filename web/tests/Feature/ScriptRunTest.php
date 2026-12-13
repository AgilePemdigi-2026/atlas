<?php

use App\Models\Collection;
use App\Models\TestCase;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\Events\JobQueued;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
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

function workScriptRun(): void
{
    Artisan::call('queue:work', ['connection' => 'script-runs', '--once' => true, '--tries' => 1]);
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
            ->postJson(route('test-cases.script.run', $testCase))
            ->assertAccepted();

        $this->getJson($response->json('status_url'))->assertOk()->assertExactJson(['state' => 'queued']);
        Http::assertNothingSent();
        expect(DB::table('jobs')->where('queue', 'script-runs')->value('payload'))->not->toContain('qa@example.test');

        workScriptRun();

        $this->getJson($response->json('status_url'))
            ->assertOk()
            ->assertExactJson([
                'state' => 'finished',
                'outcome' => 'failed',
                'result_url' => route('console', [
                    'test_case' => $testCase->getKey(),
                    'collection' => $testCase->collection_id,
                    'tab' => 'script',
                ]),
            ]);
        $script = $testCase->fresh()->generatedScript;
        expect($script->run_status->value)->toBe('failed')
            ->and($script->run_results)->toHaveCount(2)
            ->and($script->run_results[1]['status'])->toBe('FAIL')
            ->and($script->run_output)->toContain('[ATLAS]')
            ->and($script->run_output)->not->toContain('qa@example.test')
            ->and($script->ran_at)->not->toBeNull();
        Http::assertSent(fn ($request) => $request['script'] === SCRIPT_RUN_BODY
            && (array) $request['credentials'] === ['id:email' => 'qa@example.test']
            && $request['run_id'] === $response->json('run_id')
            && $request->hasHeader('X-Service-Key'));
    });

    test('owner without an auth profile sends credentials as a JSON object', function () {
        $user = User::factory()->create();
        $testCase = scriptRunTestCase($user);
        Http::preventStrayRequests();
        $sentBody = null;
        Http::fake(function ($request) use (&$sentBody) {
            $sentBody = $request->body();

            return Http::response([
                'status' => 'ok',
                'data' => [
                    'status' => 'passed',
                    'scenarios' => [['index' => 1, 'status' => 'PASS', 'detail' => '']],
                    'passed' => 1,
                    'failed' => 0,
                    'output' => "[ATLAS] scenario 1: PASS\n",
                    'timed_out' => false,
                    'exit_code' => 0,
                ],
            ], 200);
        });

        $response = $this->actingAs($user)
            ->postJson(route('test-cases.script.run', $testCase))
            ->assertAccepted();

        workScriptRun();

        expect($sentBody)->toContain('"credentials":{}');
        Http::assertSent(fn ($request) => $request['run_id'] === $response->json('run_id'));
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

    test('a service failure keeps the previous result and reports the attempt as unavailable', function () {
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
            ->postJson(route('test-cases.script.run', $testCase))
            ->assertAccepted();

        workScriptRun();

        $this->getJson($response->json('status_url'))
            ->assertOk()
            ->assertExactJson(['state' => 'unavailable']);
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

    test('run forwards the server issued id to the service', function () {
        $user = User::factory()->create();
        $testCase = scriptRunTestCase($user);
        fakeOkRun();
        $clientRunId = '123e4567-e89b-12d3-a456-426614174000';

        $response = $this->actingAs($user)
            ->withHeader('X-Run-Id', $clientRunId)
            ->postJson(route('test-cases.script.run', $testCase))
            ->assertAccepted();

        workScriptRun();

        $runId = $response->json('run_id');
        expect($runId)->toBeUuid()->not->toBe($clientRunId);
        Http::assertSent(fn ($request) => $request['run_id'] === $runId);
    });

    test('owner can fetch the live frame through the proxy', function () {
        $user = User::factory()->create();
        $testCase = scriptRunTestCase($user);
        $testCase->authProfile()->create([
            'login_url' => 'https://app.example.com/login',
            'credentials' => ['id:email' => 'qa@example.test'],
        ]);
        $png = "\x89PNG\r\n\x1a\nfake-frame";
        $start = $this->actingAs($user)
            ->postJson(route('test-cases.script.run', $testCase))
            ->assertAccepted();
        $runId = $start->json('run_id');
        Http::preventStrayRequests();
        Http::fake([
            '*/v1/run' => function () use ($start, $png) {
                $this->getJson($start->json('status_url'))
                    ->assertOk()
                    ->assertExactJson(['state' => 'running']);
                $response = $this->get($start->json('frame_url'))
                    ->assertOk()
                    ->assertHeader('Content-Type', 'image/png');
                expect($response->headers->get('Cache-Control'))->toContain('no-store');
                expect($response->getContent())->toBe($png);

                return Http::response([
                    'status' => 'ok',
                    'data' => ['status' => 'passed', 'scenarios' => [], 'output' => 'done'],
                ]);
            },
            "*/v1/runs/{$runId}/frame" => Http::response($png, 200, ['Content-Type' => 'image/png']),
        ]);

        workScriptRun();

        Http::assertSent(fn ($request) => $request->hasHeader('X-Service-Key')
            && str_contains($request->url(), "/v1/runs/{$runId}/frame"));
        $this->get($start->json('frame_url'))->assertNoContent();
    });

    test('another user cannot fetch the live frame', function () {
        $owner = User::factory()->create();
        $testCase = scriptRunTestCase($owner);
        $run = $this->actingAs($owner)
            ->postJson(route('test-cases.script.run', $testCase))
            ->assertAccepted();
        Http::preventStrayRequests();

        $this->actingAs(User::factory()->create())
            ->get($run->json('frame_url'))
            ->assertForbidden();
        $this->getJson($run->json('status_url'))->assertForbidden();

        Http::assertNothingSent();
    });

    test('an owned case cannot be used to read frames or status from a different run', function () {
        $owner = User::factory()->create();
        $otherCase = scriptRunTestCase(User::factory()->create());
        $ownCase = scriptRunTestCase($owner);
        $run = $this->actingAs($otherCase->collection->user)
            ->postJson(route('test-cases.script.run', $otherCase))
            ->assertAccepted();
        Http::preventStrayRequests();

        $this->actingAs($owner)
            ->get(route('test-cases.script.run-frame', [$ownCase, $run->json('run_id')]))
            ->assertNotFound();
        $this->getJson(route('test-cases.script.run-status', [$ownCase, $run->json('run_id')]))
            ->assertNotFound();

        Http::assertNothingSent();
    });

    test('duplicate starts reuse the queued attempt and refresh can reopen it', function () {
        $owner = User::factory()->create();
        $testCase = scriptRunTestCase($owner);
        $startUrl = route('test-cases.script.run', $testCase);
        $first = $this->actingAs($owner)->postJson($startUrl)->assertAccepted();

        $this->postJson($startUrl)->assertAccepted()->assertExactJson($first->json());

        $this->assertDatabaseCount('jobs', 1);
        $this->get(route('console', ['test_case' => $testCase->getKey()]))
            ->assertOk()
            ->assertSee($first->json('status_url'))
            ->assertSee('Lihat proses tes');
    });

    test('an enqueue failure rolls back both the attempt and the job', function () {
        $owner = User::factory()->create();
        $testCase = scriptRunTestCase($owner);
        Event::listen(JobQueued::class, fn () => throw new RuntimeException('Queue unavailable'));

        $this->actingAs($owner)
            ->postJson(route('test-cases.script.run', $testCase))
            ->assertStatus(503);

        expect($testCase->generatedScript()->first()->current_run_id)->toBeNull();
        $this->assertDatabaseCount('jobs', 0);
    });

    test('an expired job never reaches the generator and can be replaced', function () {
        $owner = User::factory()->create();
        $testCase = scriptRunTestCase($owner);
        $startUrl = route('test-cases.script.run', $testCase);
        $first = $this->actingAs($owner)->postJson($startUrl)->assertAccepted();
        Http::preventStrayRequests();
        $this->travel(5)->minutes();

        workScriptRun();

        $this->getJson($first->json('status_url'))->assertOk()->assertExactJson(['state' => 'unavailable']);
        $second = $this->postJson($startUrl)->assertAccepted();
        expect($second->json('run_id'))->not->toBe($first->json('run_id'));
        Http::assertNothingSent();
    });

    test('malformed generator data cannot update a saved result', function () {
        $owner = User::factory()->create();
        $testCase = scriptRunTestCase($owner);
        $testCase->generatedScript->update(['run_status' => 'passed', 'run_output' => 'previous']);
        fakeOkRun(['scenarios' => [['status' => 'FAIL']]]);

        $run = $this->actingAs($owner)->postJson(route('test-cases.script.run', $testCase))->assertAccepted();
        workScriptRun();

        $this->getJson($run->json('status_url'))->assertOk()->assertExactJson(['state' => 'unavailable']);
        expect($testCase->generatedScript()->first()->run_output)->toBe('previous');
    });

    test('a result arriving after regeneration cannot update the replacement script', function () {
        $owner = User::factory()->create();
        $testCase = scriptRunTestCase($owner);
        $scenario = $testCase->scenarios()->create(['name' => 'Login', 'scenario_url' => 'https://app.example.com/login']);
        $run = $this->actingAs($owner)->postJson(route('test-cases.script.run', $testCase))->assertAccepted();
        Http::preventStrayRequests();
        Http::fake([
            '*/v1/run' => function () use ($testCase, $scenario) {
                $this->post(route('test-cases.scenario-urls.generate', $testCase), [
                    'scenarios' => [['scenario_id' => $scenario->getKey(), 'scenario_url' => $scenario->scenario_url]],
                ])->assertRedirect();

                return Http::response([
                    'status' => 'ok',
                    'data' => ['status' => 'passed', 'scenarios' => [], 'output' => 'stale result'],
                ]);
            },
            '*/v1/generate' => Http::response([
                'status' => 'ok',
                'data' => ['scenarios' => [['scenario' => 'Login', 'steps' => []]], 'script' => "print('regenerated')\n"],
                'meta' => ['attempts' => 1, 'dom_source' => 'live', 'warnings' => [], 'model' => 'm', 'prompt_version' => 'v1'],
            ]),
        ]);

        workScriptRun();

        $script = $testCase->generatedScript()->first();
        expect($script->content)->toBe("print('regenerated')\n")
            ->and($script->current_run_id)->toBeNull()
            ->and($script->run_status)->toBeNull()
            ->and($script->run_output)->toBeNull();
        $this->getJson($run->json('status_url'))->assertNotFound();
    });

    test('console shows the live run popup', function () {
        $user = User::factory()->create();
        $testCase = scriptRunTestCase($user);

        $this->actingAs($user)
            ->get(route('console', ['test_case' => $testCase->getKey()]))
            ->assertOk()
            ->assertSee('data-run-popup', false)
            ->assertSee('Live browser');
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
