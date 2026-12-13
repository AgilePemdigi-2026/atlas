"""#89: run contract (Laravel -> Python script execution)."""

from __future__ import annotations

from typing import Literal
from uuid import UUID

from pydantic import BaseModel, ConfigDict, Field, field_validator, model_validator

from testgen.schemas.request import _validate_selector
from testgen.schemas.response import ResponseError


class RunRequest(BaseModel):
    """Body of POST /v1/run. Credentials become ATLAS_AUTH_* env vars only."""

    model_config = ConfigDict(extra="forbid")

    script: str = Field(min_length=1, max_length=200_000)
    credentials: dict[str, str] = Field(default_factory=dict)
    run_id: str | None = None

    @field_validator("run_id")
    @classmethod
    def _run_id_is_uuid(cls, value: str | None) -> str | None:
        if value is None:
            return None
        try:
            return str(UUID(value))
        except ValueError:
            raise ValueError("run_id must be a UUID") from None

    @model_validator(mode="after")
    def _check_credentials(self) -> RunRequest:
        for selector, value in self.credentials.items():
            _validate_selector(selector)
            if not value.strip():
                raise ValueError(f"credentials['{selector}'] must not be empty")
        return self


class ScenarioResult(BaseModel):
    """One parsed `[ATLAS] scenario N: PASS|FAIL|ERROR` line."""

    model_config = ConfigDict(extra="forbid")

    index: int
    status: Literal["PASS", "FAIL", "ERROR"]
    detail: str = ""


class RunData(BaseModel):
    """Outcome of one executed script (a timed-out run is still a result)."""

    model_config = ConfigDict(extra="forbid")

    status: Literal["passed", "failed", "error", "timeout"]
    scenarios: list[ScenarioResult]
    passed: int
    failed: int
    output: str
    timed_out: bool
    exit_code: int | None = None


class RunResponse(BaseModel):
    """Envelope returned by ``POST /v1/run``."""

    model_config = ConfigDict(extra="forbid")

    status: Literal["ok", "error"]
    data: RunData | None = None
    error: ResponseError | None = None
