"""F10/F8 tests: cheap deterministic pre-checks reject unusable unstructured stories."""

from __future__ import annotations

import pytest

from testgen.llm.errors import LlmError
from testgen.schemas.request import story_text_problem


@pytest.mark.parametrize(
    ("text", "expected"),
    [
        ("", "must be a non-empty string"),
        ("   \n\t", "must be a non-empty string"),
        ("asdf", "is too short to describe a test scenario"),
        ("........", "is too short to describe a test scenario"),
        ("12345", "is too short to describe a test scenario"),
        ("Login ok", "is too short to describe a test scenario"),
        ("login login login", "repeats the same word and describes no scenario"),
        ("Login LOGIN login", "repeats the same word and describes no scenario"),
    ],
)
def test_unusable_story_text_is_rejected(text: str, expected: str) -> None:
    assert story_text_problem(text) == expected


@pytest.mark.parametrize(
    "text",
    [
        "As a user I want to login.",
        "Sebagai pengguna, saya ingin masuk.",
        "Pengguna ingin masuk.",
        "Login gagal",
        "Skenario: Login",
        "ユーザーはログインしたいです",
        "aaaaaaaaaa",
    ],
)
def test_usable_story_text_passes(text: str) -> None:
    assert story_text_problem(text) is None


def test_extract_rejects_too_short_story_without_calling_llm() -> None:
    import httpx

    from testgen.config import Settings
    from testgen.llm.extractor import extract
    from testgen.schemas.request import GenerateRequest

    called = False

    def handler(request: httpx.Request) -> httpx.Response:
        nonlocal called
        called = True
        return httpx.Response(200, json={})

    request = GenerateRequest(user_story="asdf", dom="<html></html>")
    with pytest.raises(LlmError) as error:
        extract(
            request,
            Settings(kenari_api_key="key", service_api_key="svc"),
            transport=httpx.MockTransport(handler),
        )

    assert error.value.code == "invalid_input"
    assert error.value.http_status == 422
    assert error.value.field == "user_story"
    assert called is False


def test_scenario_urls_rejects_too_short_criteria_without_calling_llm() -> None:
    import httpx

    from testgen.config import Settings
    from testgen.scenario_urls import generate_scenario_urls
    from testgen.schemas.scenario_urls import ScenarioUrlRequest

    called = False

    def handler(request: httpx.Request) -> httpx.Response:
        nonlocal called
        called = True
        return httpx.Response(200, json={})

    with pytest.raises(LlmError) as error:
        generate_scenario_urls(
            ScenarioUrlRequest(acceptance_criteria="asdf"),
            Settings(kenari_api_key="key", service_api_key="svc"),
            transport=httpx.MockTransport(handler),
        )

    assert error.value.code == "invalid_input"
    assert error.value.http_status == 422
    assert error.value.field == "acceptance_criteria"
    assert called is False
