"""#89: execute a stored generated script and parse its [ATLAS] log."""

from __future__ import annotations

import os
import re
import shutil
import signal
import subprocess
import sys
import tempfile
from dataclasses import dataclass, field
from pathlib import Path
from typing import Literal

from testgen.codegen.selenium_generator import _env_var_name
from testgen.config import get_settings
from testgen.errors import TestgenError

__all__ = [
    "OUTPUT_CAP",
    "RunOutcome",
    "ScenarioResult",
    "ScriptRunError",
    "build_env",
    "execute_script",
    "frames_dir_for",
    "parse_atlas_output",
]

_SCENARIO_RE = re.compile(
    r"^\[ATLAS\] scenario (\d+): (PASS|FAIL|ERROR)(?:[ \t]+([^\n]*))?$", re.MULTILINE
)
_RESULT_RE = re.compile(r"^\[ATLAS\] result: (\d+) passed, (\d+) failed", re.MULTILINE)
OUTPUT_CAP = 100_000
# Persistent HOME across runs: Selenium Manager caches the browser/driver
# under ~/.cache/selenium; a cold cache costs ~25s on every run. Per-run
# isolation still comes from the temp working directory + scrubbed env.
_RUN_HOME = Path(tempfile.gettempdir()) / "atlas-home"


def _run_home() -> str:
    _RUN_HOME.mkdir(parents=True, exist_ok=True)
    return str(_RUN_HOME)


def frames_dir_for(run_id: str) -> Path:
    """Live-screenshot directory for one popup run (deleted when the run ends)."""
    return Path(tempfile.gettempdir()) / "atlas-frames" / run_id


# Installed as sitecustomize.py in the run dir when a run_id is present:
# wraps webdriver.Chrome so a daemon thread screenshots the page ~1x/s
# into ATLAS_FRAMES_DIR/latest.png for the Console popup. Never fatal:
# any failure just means no frames.
_SITECUSTOMIZE = """\
import os as _os

_frames_dir = _os.environ.get("ATLAS_FRAMES_DIR")
if _frames_dir:
    try:
        import threading as _threading

        from selenium import webdriver as _webdriver

        _orig_init = _webdriver.Chrome.__init__
        _orig_quit = _webdriver.Chrome.quit

        def _quit(self, *args, **kwargs):
            stop = getattr(self, "_atlas_stop", None)
            if stop is not None:
                stop.set()
            return _orig_quit(self, *args, **kwargs)

        def _init(self, *args, **kwargs):
            _orig_init(self, *args, **kwargs)
            stop = _threading.Event()
            self._atlas_stop = stop

            def _shoot():
                while not stop.is_set():
                    try:
                        png = self.get_screenshot_as_png()
                        if png:
                            tmp = _os.path.join(_frames_dir, ".latest.tmp")
                            with open(tmp, "wb") as fh:
                                fh.write(png)
                            _os.replace(
                                tmp, _os.path.join(_frames_dir, "latest.png")
                            )
                    except Exception:
                        pass
                    stop.wait(1.0)

            _threading.Thread(target=_shoot, daemon=True).start()

        _webdriver.Chrome.__init__ = _init
        _webdriver.Chrome.quit = _quit
    except Exception:
        pass
"""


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
    values = sorted(
        {value for value in credentials.values() if value}, key=len, reverse=True
    )
    if values:
        pattern = "|".join(re.escape(value) for value in values)
        text = re.sub(pattern, "***", text)
    if len(text) > OUTPUT_CAP:
        omitted = len(text) - OUTPUT_CAP
        text = (
            text[: OUTPUT_CAP // 2]
            + f"\n[... {omitted} chars omitted ...]\n"
            + text[-(OUTPUT_CAP // 2) :]
        )
    return text


def execute_script(
    script: str,
    credentials: dict[str, str],
    *,
    timeout: float,
    run_id: str | None = None,
) -> RunOutcome:
    """Run `script` in a temp dir with a scrubbed env and a hard timeout.

    With `run_id`, live screenshots stream to `frames_dir_for(run_id)`
    (deleted again before returning) for the Console popup.
    """
    frames_dir = frames_dir_for(run_id) if run_id else None
    if frames_dir is not None:
        frames_dir.mkdir(parents=True, exist_ok=True)
    try:
        return _execute(script, credentials, timeout, frames_dir)
    finally:
        if frames_dir is not None:
            shutil.rmtree(frames_dir, ignore_errors=True)


def _execute(
    script: str,
    credentials: dict[str, str],
    timeout: float,
    frames_dir: Path | None,
) -> RunOutcome:
    with tempfile.TemporaryDirectory(
        prefix="atlas-run-", ignore_cleanup_errors=True
    ) as tmp:
        script_path = Path(tmp) / "script.py"
        script_path.write_text(script, encoding="utf-8")
        env = build_env(credentials, _run_home())
        settings = get_settings()
        if not settings.run_headless:
            env["HEADLESS"] = "false"
            for name in ("display", "wayland_display", "xdg_runtime_dir", "xauthority"):
                value = getattr(settings, name)
                if value:
                    env[name.upper()] = value
        if frames_dir is not None:
            (Path(tmp) / "sitecustomize.py").write_text(
                _SITECUSTOMIZE, encoding="utf-8"
            )
            env["PYTHONPATH"] = tmp
            env["ATLAS_FRAMES_DIR"] = str(frames_dir)
        try:
            proc = subprocess.Popen(
                [sys.executable, str(script_path)],
                cwd=tmp,
                env=env,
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

    raw_output = (stdout or "") + (stderr or "")
    scenarios, passed, failed = parse_atlas_output(raw_output)
    output = _scrub(raw_output, credentials)
    scenarios = [
        ScenarioResult(s.index, s.status, _scrub(s.detail, credentials))
        for s in scenarios
    ]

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
