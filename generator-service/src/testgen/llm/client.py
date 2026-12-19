"""F10/F21: chat-completions client (OpenAI-compatible).

Best practice: thin wrapper over httpx, no retry here (retry is F11's job),
no DB, no logging of secrets. The timeout comes from ``Settings.llm_timeout``.
A request may carry user config (BYOK, F21); each field falls back to
``Settings`` when the user did not supply it.
"""

from __future__ import annotations

from dataclasses import dataclass
from typing import Any

import httpx

from testgen.config import Settings
from testgen.llm.errors import (
    INVALID_RESPONSE,
    LLM_AUTH_FAILED,
    LLM_TIMEOUT,
    LLM_UNAVAILABLE,
    LlmError,
)
from testgen.schemas.request import LlmConfigInput

__all__ = ["KenariClient", "ResolvedLlm", "resolve_llm"]


@dataclass(frozen=True)
class ResolvedLlm:
    """Effective LLM values for one call. Never logged or returned."""

    base_url: str
    model: str
    api_key: str

    @property
    def chat_completions_url(self) -> str:
        return f"{self.base_url.rstrip('/')}/chat/completions"


def resolve_llm(
    settings: Settings, config: LlmConfigInput | None = None
) -> ResolvedLlm:
    """User config wins per field; ``Settings`` backfills the rest."""
    return ResolvedLlm(
        base_url=(
            config.base_url if config and config.base_url else settings.llm_base_url
        ),
        model=(config.model if config and config.model else settings.llm_model),
        api_key=(
            config.api_key if config and config.api_key else settings.kenari_api_key
        ),
    )


class KenariClient:
    """POSTs chat-completions requests and returns the raw text."""

    def __init__(
        self,
        settings: Settings,
        transport: httpx.BaseTransport | None = None,
        config: LlmConfigInput | None = None,
    ) -> None:
        self._settings = settings
        self._transport = transport
        self._resolved = resolve_llm(settings, config)

    @property
    def model(self) -> str:
        """Effective model name for ``meta.model``."""
        return self._resolved.model

    def ping(self) -> str:
        """One minimal call to prove the config reaches the provider."""
        return self.complete(
            "You are a connection checker. Reply with a JSON object only.",
            'Reply with {"ok": true}.',
            timeout=min(self._settings.llm_timeout, 30.0),
        )

    def complete(self, system: str, user: str, timeout: float | None = None) -> str:
        if not self._resolved.api_key:
            raise LlmError(
                "No LLM API key is configured.",
                code=LLM_UNAVAILABLE,
                http_status=503,
                field="config",
            )
        payload = {
            "model": self._resolved.model,
            "messages": [
                {"role": "system", "content": system},
                {"role": "user", "content": user},
            ],
            "temperature": 0,
            "response_format": {"type": "json_object"},
        }
        try:
            with httpx.Client(
                transport=self._transport,
                timeout=timeout if timeout is not None else self._settings.llm_timeout,
            ) as client:
                response = client.post(
                    self._resolved.chat_completions_url,
                    headers={"Authorization": f"Bearer {self._resolved.api_key}"},
                    json=payload,
                )
        except httpx.TimeoutException as error:
            raise LlmError(
                "LLM request timed out.",
                code=LLM_TIMEOUT,
                http_status=502,
                field="llm",
            ) from error
        except httpx.HTTPError as error:
            raise LlmError(
                "LLM service is unreachable.",
                code=LLM_UNAVAILABLE,
                http_status=502,
                field="llm",
            ) from error
        if response.status_code in {401, 403}:
            raise LlmError(
                "LLM provider rejected the API key.",
                code=LLM_AUTH_FAILED,
                http_status=502,
                field="llm_config",
            )
        if response.status_code >= 500:
            raise LlmError(
                "LLM service is unavailable.",
                code=LLM_UNAVAILABLE,
                http_status=502,
                field="llm",
            )
        if response.status_code != 200:
            raise LlmError(
                "LLM request was rejected.",
                code=LLM_UNAVAILABLE,
                http_status=502,
                field="llm",
            )
        try:
            body: Any = response.json()
            return str(body["choices"][0]["message"]["content"])
        except (ValueError, KeyError, IndexError, TypeError) as error:
            raise LlmError(
                "LLM returned an unexpected response shape.",
                code=INVALID_RESPONSE,
                http_status=502,
                field="llm",
            ) from error
