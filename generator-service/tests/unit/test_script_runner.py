"""#89 runner tests: parsing, scrubbed env, timeout, credential scrubbing (offline)."""

from __future__ import annotations

import pytest

from testgen.runner import build_env, execute_script, parse_atlas_output

PASS_LOG = (
    "[ATLAS] scenario 1 step 1: navigate\n"
    "[ATLAS] scenario 1: PASS\n"
    "[ATLAS] result: 1 passed, 0 failed\n"
)
MIXED_LOG = (
    "[ATLAS] scenario 1: PASS\n"
    "[ATLAS] scenario 2: FAIL scenario 2 (Login gagal): assert_text expected 'OK'\n"
    "[ATLAS] scenario 3: ERROR WebDriverException: boom\n"
    "[ATLAS] result: 1 passed, 2 failed\n"
)


def test_parse_pass_and_mixed_logs() -> None:
    scenarios, passed, failed = parse_atlas_output(MIXED_LOG)

    assert [scenario.status for scenario in scenarios] == ["PASS", "FAIL", "ERROR"]
    assert scenarios[1].index == 2
    assert "assert_text" in scenarios[1].detail
    assert scenarios[2].detail.startswith("WebDriverException")
    assert (passed, failed) == (1, 2)


def test_parse_result_line_is_not_a_scenario() -> None:
    scenarios, passed, failed = parse_atlas_output(PASS_LOG)

    assert [scenario.status for scenario in scenarios] == ["PASS"]
    assert (passed, failed) == (1, 0)


def test_build_env_is_scrubbed_and_derives_auth_names(
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    monkeypatch.setenv("PATH", "/usr/bin:/bin")
    monkeypatch.setenv("SERVICE_API_KEY", "must-not-leak")
    monkeypatch.setenv("KENARI_API_KEY", "must-not-leak")

    env = build_env({"id:email": "qa@example.test", "id:password": "s3cr3t"}, "/tmp/x")

    assert env["HEADLESS"] == "true"
    assert env["HOME"] == "/tmp/x"
    assert env["PATH"] == "/usr/bin:/bin"
    assert env["ATLAS_AUTH_ID_EMAIL"] == "qa@example.test"
    assert env["ATLAS_AUTH_ID_PASSWORD"] == "s3cr3t"
    assert "SERVICE_API_KEY" not in env
    assert "KENARI_API_KEY" not in env
    assert all(
        key in {"PATH", "HOME", "HEADLESS"} or key.startswith("ATLAS_AUTH_")
        for key in env
    )


def test_duplicate_selectors_get_suffixed_env_names(
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    monkeypatch.delenv("PATH", raising=False)

    env = build_env({"id:email": "a", "ID:email": "b"}, "/tmp/x")

    assert env["ATLAS_AUTH_ID_EMAIL"] == "a"
    assert env["ATLAS_AUTH_ID_EMAIL_2"] == "b"
    assert "PATH" not in env


def test_execute_trivial_script_passes() -> None:
    script = "print('[ATLAS] scenario 1: PASS', flush=True)\n"
    script += "print('[ATLAS] result: 1 passed, 0 failed', flush=True)\n"

    outcome = execute_script(script, {}, timeout=10.0)

    assert outcome.status == "passed"
    assert outcome.passed == 1
    assert outcome.failed == 0
    assert outcome.exit_code == 0
    assert outcome.timed_out is False
    assert outcome.scenarios[0].status == "PASS"


def test_execute_script_without_atlas_lines_is_error_with_output() -> None:
    script = (
        "import sys\n"
        "print('Missing environment variable ATLAS_AUTH_ID_EMAIL.', file=sys.stderr)\n"
        "raise SystemExit(1)\n"
    )

    outcome = execute_script(script, {}, timeout=10.0)

    assert outcome.status == "error"
    assert outcome.scenarios == []
    assert "Missing environment variable" in outcome.output


def test_execute_times_out_and_kills_process_group() -> None:
    script = (
        "import time\nprint('[ATLAS] scenario 1: PASS', flush=True)\ntime.sleep(30)\n"
    )

    outcome = execute_script(script, {}, timeout=1.0)

    assert outcome.timed_out is True
    assert outcome.status == "timeout"
    assert outcome.exit_code is None
    assert [scenario.status for scenario in outcome.scenarios] == ["PASS"]


def test_credential_values_are_scrubbed_from_output() -> None:
    script = (
        "import os, sys\n"
        "print('value=' + os.environ.get('ATLAS_AUTH_ID_EMAIL', ''), flush=True)\n"
        "print('[ATLAS] scenario 1: PASS', flush=True)\n"
        "sys.exit(0)\n"
    )

    outcome = execute_script(script, {"id:email": "qa@example.test"}, timeout=10.0)

    assert "qa@example.test" not in outcome.output
    assert "***" in outcome.output
