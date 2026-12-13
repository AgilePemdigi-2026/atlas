"""#89 transport tests: auth gate and the POST /v1/run contract (fake runner)."""

from __future__ import annotations

from collections.abc import Callable

from fastapi import FastAPI
from fastapi.testclient import TestClient

from testgen.api.routes.run import router as run_router
from testgen.config import Settings, get_settings
from testgen.runner import RunOutcome, ScenarioResult, ScriptRunError

SCRIPT = "print('[ATLAS] scenario 1: PASS', flush=True)\n"


def _client(
    runner: Callable[..., RunOutcome] | None = None,
    *,
    service_api_key: str = "svc",
) -> TestClient:
    app = FastAPI()
    app.include_router(run_router)
    if runner is not None:
        app.state.script_runner = runner
    app.dependency_overrides[get_settings] = lambda: Settings(
        service_api_key=service_api_key,
    )
    return TestClient(app)


def test_run_requires_service_key() -> None:
    calls: list[dict] = []

    def fake(script: str, credentials: dict[str, str], *, timeout: float) -> RunOutcome:
        calls.append({"script": script, "credentials": credentials, "timeout": timeout})
        return RunOutcome(status="passed")

    response = _client(fake).post("/v1/run", json={"script": SCRIPT})

    assert response.status_code == 401
    assert calls == []


def test_run_unset_server_key_is_503() -> None:
    response = _client(service_api_key="").post(
        "/v1/run",
        headers={"X-Service-Key": "anything"},
        json={"script": SCRIPT},
    )

    assert response.status_code == 503


def test_run_ok_envelope() -> None:
    captured: dict[str, object] = {}

    def fake(script: str, credentials: dict[str, str], *, timeout: float) -> RunOutcome:
        captured.update(script=script, credentials=credentials, timeout=timeout)
        return RunOutcome(
            status="passed",
            scenarios=[ScenarioResult(index=1, status="PASS")],
            passed=1,
            failed=0,
            output="[ATLAS] scenario 1: PASS\n",
            timed_out=False,
            exit_code=0,
        )

    response = _client(fake).post(
        "/v1/run",
        headers={"X-Service-Key": "svc"},
        json={"script": SCRIPT, "credentials": {"id:email": "qa@example.test"}},
    )

    assert response.status_code == 200
    body = response.json()
    assert body["status"] == "ok"
    assert body["data"]["status"] == "passed"
    assert body["data"]["scenarios"][0]["status"] == "PASS"
    assert body["data"]["passed"] == 1
    assert captured["script"] == SCRIPT
    assert captured["credentials"] == {"id:email": "qa@example.test"}
    assert captured["timeout"] == 120.0


def test_run_blank_script_is_422_and_runner_not_called() -> None:
    calls: list[dict] = []

    def fake(script: str, credentials: dict[str, str], *, timeout: float) -> RunOutcome:
        calls.append({"script": script})
        return RunOutcome(status="passed")

    response = _client(fake).post(
        "/v1/run", headers={"X-Service-Key": "svc"}, json={"script": "   "}
    )

    assert response.status_code == 422
    assert response.json()["error"]["code"] == "invalid_input"
    assert calls == []


def test_run_unparseable_script_is_422() -> None:
    def fake(script: str, credentials: dict[str, str], *, timeout: float) -> RunOutcome:
        raise AssertionError("runner must not be called for unparseable script")

    response = _client(fake).post(
        "/v1/run", headers={"X-Service-Key": "svc"}, json={"script": "def broken(:"}
    )

    assert response.status_code == 422
    assert response.json()["error"]["code"] == "invalid_input"


def test_run_rejects_unknown_fields() -> None:
    response = _client(lambda *a, **k: RunOutcome(status="passed")).post(
        "/v1/run",
        headers={"X-Service-Key": "svc"},
        json={"script": SCRIPT, "surprise": True},
    )

    assert response.status_code == 422


def test_run_runner_failure_is_502_envelope() -> None:
    def fake(script: str, credentials: dict[str, str], *, timeout: float) -> RunOutcome:
        raise ScriptRunError("Failed to start the script runner.")

    response = _client(fake).post(
        "/v1/run", headers={"X-Service-Key": "svc"}, json={"script": SCRIPT}
    )

    assert response.status_code == 502
    body = response.json()
    assert body["status"] == "error"
    assert body["error"]["code"] == "internal_error"
