<?php

namespace App\Enums;

enum ScriptRunStatus: string
{
    case Passed = 'passed';
    case Failed = 'failed';
    case Error = 'error';
    case Timeout = 'timeout';
}
