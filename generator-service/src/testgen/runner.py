"""#89: execute a stored generated script and parse its [ATLAS] log."""

from __future__ import annotations

import os
import re
import signal
import subprocess
import sys
import tempfile
from dataclasses import dataclass, field
from pathlib import Path
from typing import Literal

from testgen.codegen.selenium_generator import _env_var_name
from testgen.errors import TestgenError

__all__ = [
    "OUTPUT_CAP",
    "RunOutcome",
    "ScenarioResult",
    "ScriptRunError",
    "build_env",
    "execute_script",
    "parse_atlas_output",
]

_SCENARIO_RE = re.compile(
    r"^\[ATLAS\] scenario (\d+): (PASS|FAIL|ERROR)(?:[ \t]+([^\n]*))?$", re.MULTILINE
)
_RESULT_RE = re.compile(r"^\[ATLAS\] result: (\d+) passed, (\d+) failed", re.MULTILINE)
OUTPUT_CAP = 100_000


@dataclass(frozen=True)
class ScenarioResult:
    index: int
    status: Literal["PASS", "FAIL", "ERROR"]
    detail: str = ""


@dataclass(frozen=True)
class RunOutcome:
    status: Literal["passed", "failed", "error", "timeout"]
    scenarios: list[ScenarioResult] = field(default_factory=list)
    passed: int = 0
    failed: int = 0
    output: str = ""
    timed_out: bool = False
    exit_code: int | None = None


class ScriptRunError(TestgenError):
    """Runner infrastructure failure (e.g. the subprocess could not start)."""


def parse_atlas_output(
    text: str,
) -> tuple[list[ScenarioResult], int, int]:
    """Parse `[ATLAS]` scenario/result lines; ignore everything else."""
    scenarios = [
        ScenarioResult(
            index=int(match.group(1)),
            status=match.group(2),  # type: ignore[arg-type]
            detail=(match.group(3) or "").strip(),
        )
        for match in _SCENARIO_RE.finditer(text)
    ]
    result = _RESULT_RE.search(text)
    if result is not None:
        return scenarios, int(result.group(1)), int(result.group(2))
    passed = sum(1 for scenario in scenarios if scenario.status == "PASS")
    return scenarios, passed, len(scenarios) - passed


def build_env(credentials: dict[str, str], home: str) -> dict[str, str]:
    """Scrubbed subprocess env: PATH (if set), HOME, HEADLESS, ATLAS_AUTH_* only."""
    env: dict[str, str] = {}
    if "PATH" in os.environ:
        env["PATH"] = os.environ["PATH"]
    env["HOME"] = home
    env["HEADLESS"] = "true"
    taken: set[str] = set()
    for selector, value in credentials.items():
        env[_env_var_name(selector, taken)] = value
    return env


def _scrub(text: str, credentials: dict[str, str]) -> str:
    for value in credentials.values():
        if value:
            text = text.replace(value, "***")
    if len(text) > OUTPUT_CAP:
        omitted = len(text) - OUTPUT_CAP
        text = (
            text[: OUTPUT_CAP // 2]
            + f"\n[... {omitted} chars omitted ...]\n"
            + text[-(OUTPUT_CAP // 2) :]
        )
    return text


def execute_script(
    script: str, credentials: dict[str, str], *, timeout: float
) -> RunOutcome:
    """Run `script` in a temp dir with a scrubbed env and a hard timeout."""
    with tempfile.TemporaryDirectory(
        prefix="atlas-run-", ignore_cleanup_errors=True
    ) as tmp:
        script_path = Path(tmp) / "script.py"
        script_path.write_text(script, encoding="utf-8")
        try:
            proc = subprocess.Popen(
                [sys.executable, str(script_path)],
                cwd=tmp,
                env=build_env(credentials, tmp),
                stdout=subprocess.PIPE,
                stderr=subprocess.PIPE,
                text=True,
                start_new_session=True,
            )
        except OSError as error:
            raise ScriptRunError("Failed to start the script runner.") from error
        try:
            stdout, stderr = proc.communicate(timeout=timeout)
            timed_out, exit_code = False, proc.returncode
        except subprocess.TimeoutExpired:
            try:
                os.killpg(os.getpgid(proc.pid), signal.SIGKILL)
            except ProcessLookupError, PermissionError:
                proc.kill()
            stdout, stderr = proc.communicate()
            timed_out, exit_code = True, None

    output = _scrub((stdout or "") + (stderr or ""), credentials)
    scenarios, passed, failed = parse_atlas_output(output)

    if timed_out:
        status: Literal["passed", "failed", "error", "timeout"] = "timeout"
    elif not scenarios:
        status = "error"
    elif failed > 0:
        status = "failed"
    elif exit_code == 0:
        status = "passed"
    else:
        status = "error"

    return RunOutcome(
        status=status,
        scenarios=scenarios,
        passed=passed,
        failed=failed,
        output=output,
        timed_out=timed_out,
        exit_code=exit_code,
    )
