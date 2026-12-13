"""#89 integration test: POST /v1/run executes a real generated script."""

from __future__ import annotations

from fastapi import FastAPI
from fastapi.testclient import TestClient
from support import SCENARIO_DIR, load_scenario

from testgen.api.routes.run import router as run_router
from testgen.codegen.selenium_generator import AuthSpec, generate_script
from testgen.config import Settings, get_settings


def _client() -> TestClient:
    app = FastAPI()
    app.include_router(run_router)
    app.dependency_overrides[get_settings] = lambda: Settings(
        service_api_key="svc",
        run_timeout=120.0,
    )
    return TestClient(app)


def test_run_executes_golden_script_against_fixture_app(
    base_url: str, chrome_driver: object
) -> None:
    payload = load_scenario(SCENARIO_DIR / "happy_path.json", base_url)
    script = generate_script(payload)

    response = _client().post(
        "/v1/run",
        headers={"X-Service-Key": "svc"},
        json={"script": script, "credentials": {}},
    )

    body = response.json()
    assert response.status_code == 200, response.text
    assert body["status"] == "ok"
    assert body["data"]["status"] == "passed"
    assert body["data"]["scenarios"][0]["status"] == "PASS"


def test_run_auth_script_passes_without_leaking_credentials(
    base_url: str, chrome_driver: object
) -> None:
    payload = load_scenario(SCENARIO_DIR / "happy_path.json", base_url)
    script = generate_script(
        payload,
        auth=AuthSpec(
            login_url=f"{base_url}/login.html",
            selectors=("id:email", "id:password"),
        ),
    )

    response = _client().post(
        "/v1/run",
        headers={"X-Service-Key": "svc"},
        json={
            "script": script,
            "credentials": {
                "id:email": "qa@example.test",
                "id:password": "s3cr3t",
            },
        },
    )

    body = response.json()
    assert response.status_code == 200, response.text
    assert body["data"]["status"] == "passed"
    assert "qa@example.test" not in response.text
    assert "s3cr3t" not in response.text
