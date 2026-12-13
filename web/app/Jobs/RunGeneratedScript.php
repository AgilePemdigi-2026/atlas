<?php

namespace App\Jobs;

use App\Enums\GeneratedScriptStatus;
use App\Enums\ScriptRunAttemptState;
use App\Models\GeneratedScript;
use App\Services\Generator\ScriptRunClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class RunGeneratedScript implements ShouldQueue
{
    use Queueable;

    public const int TIMEOUT = 195;

    public int $tries = 1;

    public int $timeout = self::TIMEOUT;

    public bool $failOnTimeout = true;

    public function __construct(public int $scriptId, public string $runId)
    {
        $this->onConnection('script-runs')->beforeCommit();
    }

    public function handle(): void
    {
        $now = now();
        $claimed = $this->attempt()
            ->where('current_run_state', ScriptRunAttemptState::Queued)
            ->where('current_run_deadline', '>', $now)
            ->update([
                'current_run_state' => ScriptRunAttemptState::Running,
                'current_run_deadline' => $now->copy()->addSeconds(self::TIMEOUT),
            ]);

        if ($claimed === 0) {
            return;
        }

        $script = $this->attempt()->with('llmOutput.testCase.authProfile')->first();

        if ($script === null) {
            return;
        }

        $result = (new ScriptRunClient(
            url: (string) config('services.generator.url'),
            key: (string) config('services.generator.key'),
            timeout: 180,
        ))->run($script->content, $script->llmOutput->testCase->authProfile?->credentials ?? [], $this->runId);

        if (! $result->ok) {
            $this->failed();

            return;
        }

        $data = $result->payload['data'];

        $this->attempt()
            ->where('current_run_state', ScriptRunAttemptState::Running)
            ->where('current_run_deadline', '>', now())
            ->update([
                'current_run_state' => ScriptRunAttemptState::Finished,
                'current_run_deadline' => null,
                'run_status' => $data['status'],
                'run_results' => json_encode($data['scenarios'], JSON_THROW_ON_ERROR),
                'run_output' => $data['output'],
                'ran_at' => now(),
            ]);
    }

    public function failed(?Throwable $exception = null): void
    {
        $this->attempt()
            ->whereIn('current_run_state', [ScriptRunAttemptState::Queued, ScriptRunAttemptState::Running])
            ->update([
                'current_run_state' => ScriptRunAttemptState::Unavailable,
                'current_run_deadline' => null,
            ]);
    }

    /** @return Builder<GeneratedScript> */
    private function attempt(): Builder
    {
        return GeneratedScript::query()->whereKey($this->scriptId)
            ->where('status', GeneratedScriptStatus::Completed)
            ->where('current_run_id', $this->runId);
    }
}
