"""F21: POST /v1/llm-test — probe a user LLM config without generating."""

from __future__ import annotations

from fastapi import APIRouter, Depends, Request
from fastapi.responses import JSONResponse

from testgen.api.deps import require_service_key
from testgen.config import Settings, get_settings
from testgen.llm.client import KenariClient, resolve_llm
from testgen.llm.errors import LlmError
from testgen.schemas.llm_test import (
    LlmTestData,
    LlmTestMeta,
    LlmTestRequest,
    LlmTestResponse,
)
from testgen.schemas.response import ResponseError

__all__ = ["router"]

router = APIRouter()


@router.post("/v1/llm-test")
def llm_test(
    body: LlmTestRequest,
    request: Request,
    _: None = Depends(require_service_key),
    settings: Settings = Depends(get_settings),  # noqa: B008 - FastAPI DI idiom
) -> JSONResponse:
    """Run one minimal chat call with the resolved config."""
    transport = getattr(request.app.state, "llm_transport", None)
    client = KenariClient(settings, transport=transport, config=body.llm_config)
    try:
        client.ping()
    except LlmError as error:
        payload = LlmTestResponse(
            status="error",
            meta=LlmTestMeta(model=resolve_llm(settings, body.llm_config).model),
            error=ResponseError(**error.to_dict()),
        )
        return JSONResponse(status_code=error.http_status, content=payload.model_dump())
    return JSONResponse(
        status_code=200,
        content=LlmTestResponse(
            status="ok",
            data=LlmTestData(model=client.model),
            meta=LlmTestMeta(model=client.model),
        ).model_dump(),
    )
