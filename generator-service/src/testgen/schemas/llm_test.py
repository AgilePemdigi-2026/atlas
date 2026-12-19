"""F21: connection-probe contract (Laravel -> Python)."""

from __future__ import annotations

from typing import Literal

from pydantic import BaseModel, ConfigDict

from testgen.schemas.request import LlmConfigInput
from testgen.schemas.response import ResponseError


class LlmTestRequest(BaseModel):
    """Config to probe. The key stays in memory only."""

    model_config = ConfigDict(extra="forbid")

    llm_config: LlmConfigInput


class LlmTestData(BaseModel):
    model_config = ConfigDict(extra="forbid")

    model: str = ""


class LlmTestMeta(BaseModel):
    model_config = ConfigDict(extra="forbid")

    model: str = ""


class LlmTestResponse(BaseModel):
    """Envelope returned by ``POST /v1/llm-test``."""

    model_config = ConfigDict(extra="forbid")

    status: Literal["ok", "error"]
    data: LlmTestData | None = None
    meta: LlmTestMeta = LlmTestMeta()
    error: ResponseError | None = None
