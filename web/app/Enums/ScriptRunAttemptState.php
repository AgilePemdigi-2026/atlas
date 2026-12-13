<?php

namespace App\Enums;

enum ScriptRunAttemptState: string
{
    case Queued = 'queued';
    case Running = 'running';
    case Finished = 'finished';
    case Unavailable = 'unavailable';

    public function isActive(): bool
    {
        return $this === self::Queued || $this === self::Running;
    }
}
