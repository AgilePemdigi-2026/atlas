<?php

namespace App\Http\Controllers;

use App\Enums\GeneratedScriptStatus;
use App\Enums\ScriptRunAttemptState;
use App\Jobs\RunGeneratedScript;
use App\Models\GeneratedScript;
use App\Models\TestCase;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ConsoleController extends Controller
{
    public const SCRIPT_EXTENSION = 'py';

    public function __invoke(Request $request): View
    {
        $collections = $request->user()
            ->collections()
            ->with([
                'testCases' => fn ($query) => $query
                    ->select(['test_case_id', 'collection_id', 'name', 'user_story', 'acceptance_criteria', 'base_url', 'status'])
                    ->latest(),
            ])
            ->orderBy('name')
            ->get();

        $selected = $collections
            ->flatMap(fn ($collection) => $collection->testCases)
            ->firstWhere('test_case_id', $request->integer('test_case'));

        // Ambil generated script, auth profile F7, skenario, dan jumlah skenario.
        $selected?->load(['generatedScript', 'authProfile', 'scenarios'])
            ->loadCount('scenarios');

        $activeResultTab = $request->query('tab');

        if (! in_array($activeResultTab, ['scenario', 'script'], true)) {
            $activeResultTab = $selected?->generatedScript ? 'script' : 'scenario';
        }

        // Tentukan Collection aktif dari Test Case atau query parameter.
        $requestedCollectionId = $selected?->collection_id
            ?? $request->integer('collection');

        $activeCollection = $collections->first(
            fn ($collection) => $collection->getKey() == $requestedCollectionId
        );

        // Jika Collection tidak ditemukan, pilih Collection pertama milik user.
        $activeCollection ??= $collections->first();

        return view('console', [
            'collections' => $collections,
            'selected' => $selected,
            'activeCollectionId' => $activeCollection?->getKey(),
            'activeResultTab' => $activeResultTab,
        ]);
    }

    public function download(TestCase $testCase): StreamedResponse
    {
        Gate::authorize('view', $testCase);

        $script = $testCase->generatedScript;

        abort_if($script === null, 404);

        return response()->streamDownload(function () use ($script) {
            echo $script->content;
        }, self::scriptFilename($testCase), [
            'Content-Type' => 'text/plain; charset=UTF-8',
        ]);
    }

    public function run(TestCase $testCase): JsonResponse
    {
        Gate::authorize('view', $testCase);

        $script = $testCase->generatedScript;

        abort_if(
            $script === null || $script->status !== GeneratedScriptStatus::Completed,
            404
        );

        try {
            $runId = DB::transaction(function () use ($script): ?string {
                $runId = (string) Str::uuid();
                $now = now();
                $completedScript = GeneratedScript::query()->whereKey($script->getKey())
                    ->where('status', GeneratedScriptStatus::Completed);

                $started = (clone $completedScript)
                    ->where(fn ($query) => $query->whereNull('current_run_deadline')
                        ->orWhere('current_run_deadline', '<=', $now))
                    ->update([
                        'current_run_id' => $runId,
                        'current_run_state' => ScriptRunAttemptState::Queued,
                        'current_run_deadline' => $now->copy()->addMinutes(5),
                    ]);

                if ($started === 0) {
                    return $completedScript->value('current_run_id');
                }

                // The job and the attempt use the same database transaction.
                Bus::dispatch(new RunGeneratedScript($script->getKey(), $runId));

                return $runId;
            });
        } catch (Throwable $error) {
            report($error);

            return response()->json(['message' => 'Tes tidak dapat dimulai. Coba lagi.'], 503);
        }

        abort_if($runId === null, 404);

        return response()->json([
            'run_id' => $runId,
            'status_url' => route('test-cases.script.run-status', [$testCase, $runId]),
            'frame_url' => route('test-cases.script.run-frame', [$testCase, $runId]),
        ], 202, ['Cache-Control' => 'no-store']);
    }

    public function runStatus(TestCase $testCase, string $runId): JsonResponse
    {
        $script = $this->authorizeRun($testCase, $runId);
        $state = $script->currentRunState();
        $data = ['state' => $state->value];

        if ($state === ScriptRunAttemptState::Finished) {
            $data['outcome'] = $script->run_status->value;
            $data['result_url'] = route('console', [
                'test_case' => $testCase->getKey(),
                'collection' => $testCase->collection_id,
                'tab' => 'script',
            ]);
        }

        return response()->json($data, headers: ['Cache-Control' => 'no-store']);
    }

    /**
     * Proxy the latest live screenshot of a popup run from the service.
     * Frames only exist while the authorized attempt executes.
     */
    public function runFrame(TestCase $testCase, string $runId): HttpResponse
    {
        $script = $this->authorizeRun($testCase, $runId);
        $headers = ['Cache-Control' => 'no-store'];

        if ($script->currentRunState() !== ScriptRunAttemptState::Running) {
            return response()->noContent(headers: $headers);
        }

        try {
            $response = Http::withHeaders([
                'X-Service-Key' => (string) config('services.generator.key'),
                'Accept' => 'image/png',
            ])
                ->connectTimeout(1)
                ->timeout(2)
                ->get(rtrim((string) config('services.generator.url'), '/')."/v1/runs/{$runId}/frame");
        } catch (ConnectionException) {
            return response('', 502, $headers);
        }

        if ($response->notFound()) {
            return response()->noContent(headers: $headers);
        }

        if (! $response->ok() || $response->header('Content-Type') !== 'image/png') {
            return response('', 502, $headers);
        }

        return response($response->body(), 200, $headers + ['Content-Type' => 'image/png']);
    }

    private function authorizeRun(TestCase $testCase, string $runId): GeneratedScript
    {
        Gate::authorize('view', $testCase);

        $script = $testCase->generatedScript;

        abort_if($script?->current_run_id !== $runId || $script->current_run_state === null, 404, headers: [
            'Cache-Control' => 'no-store',
        ]);

        return $script;
    }

    public static function scriptFilename(TestCase $testCase): string
    {
        return 'test_'.(Str::slug($testCase->name, '_') ?: 'test_case').'.'.self::SCRIPT_EXTENSION;
    }
}
