<?php

namespace App\Models;

use App\Enums\GeneratedScriptStatus;
use App\Enums\ScriptRunAttemptState;
use App\Enums\ScriptRunStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'content', 'status', 'unresolved_step', 'run_status', 'run_results', 'run_output', 'ran_at',
    'current_run_id', 'current_run_state', 'current_run_deadline',
])]
class GeneratedScript extends Model
{
    const UPDATED_AT = null;

    protected $primaryKey = 'generated_script_id';

    protected function casts(): array
    {
        return [
            'status' => GeneratedScriptStatus::class,
            'run_status' => ScriptRunStatus::class,
            'run_results' => 'array',
            'ran_at' => 'datetime',
            'current_run_state' => ScriptRunAttemptState::class,
            'current_run_deadline' => 'datetime',
        ];
    }

    public function currentRunState(): ?ScriptRunAttemptState
    {
        $state = $this->current_run_state;

        if ($state?->isActive() && ! $this->current_run_deadline?->isFuture()) {
            return ScriptRunAttemptState::Unavailable;
        }

        return $state;
    }

    public function llmOutput(): BelongsTo
    {
        return $this->belongsTo(LlmOutput::class, 'llm_output_id');
    }
}
