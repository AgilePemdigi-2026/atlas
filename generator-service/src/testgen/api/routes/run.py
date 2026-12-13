"""#89: POST /v1/run — Laravel -> Python stored-script execution."""

from __future__ import annotations

import ast
from uuid import UUID

from fastapi import APIRouter, Depends, Request, Response
from fastapi.responses import JSONResponse

from testgen.api.deps import require_service_key
from testgen.config import Settings, get_settings
from testgen.runner import (
    RunOutcome,
    ScriptRunError,
    execute_script,
    frames_dir_for,
)
from testgen.schemas.response import ResponseError
from testgen.schemas.run import RunData, RunRequest, RunResponse, ScenarioResult

__all__ = ["router"]

router = APIRouter()


def _error_response(code: str, message: str, status_code: int) -> JSONResponse:
    payload = RunResponse(
        status="error",
        error=ResponseError(code=code, message=message),
    )
    return JSONResponse(status_code=status_code, content=payload.model_dump())


def _to_data(outcome: RunOutcome) -> RunData:
    return RunData(
        status=outcome.status,
        scenarios=[
            ScenarioResult(index=s.index, status=s.status, detail=s.detail)
            for s in outcome.scenarios
        ],
        passed=outcome.passed,
        failed=outcome.failed,
        output=outcome.output,
        timed_out=outcome.timed_out,
        exit_code=outcome.exit_code,
    )


@router.post("/v1/run")
def run(
    body: RunRequest,
    request: Request,
    _: None = Depends(require_service_key),
    settings: Settings = Depends(get_settings),  # noqa: B008 - FastAPI DI idiom
) -> JSONResponse:
    """Execute the stored generated script and return its parsed [ATLAS] result."""
    if not body.script.strip():
        return _error_response("invalid_input", "Script must not be blank.", 422)
    try:
        ast.parse(body.script)
    except SyntaxError:
        return _error_response("invalid_input", "Script is not valid Python.", 422)

    runner = getattr(request.app.state, "script_runner", execute_script)
    try:
        outcome = runner(
            body.script,
            body.credentials,
            timeout=settings.run_timeout,
            run_id=body.run_id,
        )
    except ScriptRunError as error:
        return _error_response(error.code, error.message, 502)

    payload = RunResponse(status="ok", data=_to_data(outcome))
    return JSONResponse(status_code=200, content=payload.model_dump())


@router.get("/v1/runs/{run_id}/frame", response_model=None)
def run_frame(
    run_id: str,
    _: None = Depends(require_service_key),
) -> Response:
    """Latest live screenshot for a popup run (404 until the first frame)."""
    try:
        normalized = str(UUID(run_id))
    except ValueError:
        return JSONResponse(status_code=404, content={"detail": "not found"})
    frame = frames_dir_for(normalized) / "latest.png"
    try:
        content = frame.read_bytes()
    except FileNotFoundError:
        return JSONResponse(status_code=404, content={"detail": "not ready"})
    return Response(
        content,
        media_type="image/png",
        headers={"Cache-Control": "no-store"},
    )
