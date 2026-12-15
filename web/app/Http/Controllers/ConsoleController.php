<?php

namespace App\Http\Controllers;

use App\Enums\GeneratedScriptStatus;
use App\Models\TestCase;
use App\Services\Generator\ScriptRunClient;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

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

    public function run(TestCase $testCase): RedirectResponse
    {
        Gate::authorize('view', $testCase);

        $script = $testCase->generatedScript;

        abort_if(
            $script === null || $script->status !== GeneratedScriptStatus::Completed,
            404
        );

        $result = (new ScriptRunClient(
            url: (string) config('services.generator.url'),
            key: (string) config('services.generator.key'),
            timeout: (int) config('services.generator.timeout'),
        ))->run($script->content, $testCase->authProfile?->credentials ?? []);

        $redirect = redirect()->route('console', [
            'test_case' => $testCase->getKey(),
            'collection' => $testCase->collection_id,
            'tab' => 'script',
        ]);

        if (! $result->ok) {
            // A failed run attempt keeps the previous run on record.
            return $redirect->withErrors(['run' => $result->copy]);
        }

        $data = $result->payload['data'];

        $script->update([
            'run_status' => $data['status'],
            'run_results' => $data['scenarios'],
            'run_output' => $data['output'],
            'ran_at' => now(),
        ]);

        return $redirect->with(
            'status',
            "Run finished: {$data['passed']} passed, {$data['failed']} failed."
        );
    }

    public static function scriptFilename(TestCase $testCase): string
    {
        return 'test_'.(Str::slug($testCase->name, '_') ?: 'test_case').'.'.self::SCRIPT_EXTENSION;
    }
}
