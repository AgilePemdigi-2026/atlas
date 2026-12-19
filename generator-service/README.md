# ATLAS generator service

[ATLAS overview](../README.md) · [Web application](../web/README.md) · [Browser tests](../bdd/README.md)

This Python service converts user stories and Gherkin scenarios into Selenium scripts.
A language model proposes structured steps. The service validates those steps and uses fixed rules to generate Python.
Laravel calls the API and stores the results. The generator has no database connection.

## Local development

Use Python 3.14 or later, uv, and Chrome. For both services, follow the [local setup](../README.md#run-locally).
For the generator alone, copy [`.env.example`](.env.example) to `.env` if the file does not exist.
Set the keys below, then run these commands from `generator-service/`:

```sh
uv sync
uv run uvicorn testgen.main:app --host 127.0.0.1 --port 8001
```

Open [the health endpoint](http://127.0.0.1:8001/health) to confirm that the service responds.
Use port `18001` from the host if you run the local Docker stack.

## Environment variables

| Variable | Purpose |
| --- | --- |
| `SERVICE_API_KEY` | Shared secret. Set `GENERATOR_SERVICE_KEY` in `web/.env` to the same value. |
| `KENARI_API_KEY` | Default provider key for requests without a user key |
| `LLM_BASE_URL` | Provider API address, normally `https://kenari.id/v1` |
| `LLM_MODEL` | Default model, `gpt-6-luna` |
| `LLM_TIMEOUT` | Timeout in seconds. The service defaults to 30. The example file sets 120 for slow requests. |
| `MAX_RETRIES` | Maximum feedback retries after the first extraction attempt, up to 3 |

## Generation workflow

1. [Request validation](src/testgen/schemas/request.py) checks the story, optional login profile, and model settings.
2. [Extraction](src/testgen/llm/extractor.py) prepares the page structure, also called the document object model (DOM).
3. The model proposes actions. [Validation](src/testgen/validation/) checks step order and page targets. Invalid output can trigger a retry with feedback.
4. [Code generation](src/testgen/codegen/) checks the step structure again and renders the script without another browser or model call.

`meta.dom_source` identifies the evidence available to the model:

| Source | Meaning |
| --- | --- |
| `snapshot` | The caller supplied `dom`. The service uses it instead of opening the page. |
| `live` | The service opened the target in headless Chrome and captured the page. |
| `minimal` | No snapshot or target URL was available. Review guessed targets and `meta.warnings`. |

A failed page load or rejected login returns an error. The service does not silently switch to `minimal`.

## API reference

Laravel sends `X-Service-Key` on all three `POST` routes. The browser calls Laravel only.
See the [request and response schemas](src/testgen/schemas/) for the complete field definitions.

### `GET /health`

Returns `status: "ok"` and the service version. This checks the process, not the model provider.

### `POST /v1/generate`

Send a `user_story` with at least ten letters. A repeated word alone does not describe a scenario.
For example:

```json
{
  "user_story": "As a user, I want to open my dashboard after sign-in.",
  "acceptance_criteria": "Scenario: Sign in\nGiven I am on the login page\nWhen I click Submit\nThen I see Welcome",
  "base_url": "https://example.test",
  "scenarios": [{"name": "Sign in", "scenario_url": "https://example.test/login"}]
}
```

Replace the example addresses with pages the generator can reach.
Optional fields include `test_case_id`, `dom`, `auth_profile`, `llm_config`, and `options.max_retries`.
The retry limit is the lowest of the request limit, `MAX_RETRIES`, and 3.

On success, `status` is `ok`. The same response contains `data.scenarios` and `data.script`.
Use `meta.model`, `meta.dom_source`, and `meta.warnings` to review the result.

### `POST /v1/scenario-urls`

Send `acceptance_criteria` and optionally `base_url`, `test_case_name`, and `llm_config`.
The service suggests a starting URL for each scenario. It does not visit pages or use an authentication profile.

```json
{
  "status": "ok",
  "data": {"scenarios": [{"name": "Sign in", "scenario_url": "https://example.test/login"}]},
  "meta": {"model": "gpt-6-luna", "prompt_version": "v1", "warnings": []}
}
```

Laravel requests suggestions when the criteria or base URL changes.
If the call fails, times out, or returns malformed data, Laravel keeps the existing scenario table.

### `POST /v1/llm-test`

The **Test connection** button in Profile Settings sends a required `llm_config` object.
The service makes one small chat request and returns the effective model in `data.model`.

### User model settings

Laravel encrypts each user's provider key in the `users` table. It can send `llm_config` on all three `POST` routes.
The object requires `api_key`. If the user omits `model` or `base_url`, the service uses its own value for that field.

The provider `base_url` must be an absolute HTTPS URL. HTTP is allowed only for loopback addresses.
Do not include credentials, a query string, or a fragment.
If a user key fails, the service never retries with the server key.
Provider responses `401` and `403` become `llm_auth_failed` (HTTP `502`). `meta.model` reports the effective model.

## Supported actions

The internal `generate_script()` function accepts [structured scenarios](tests/fixtures/golden/happy_path.json), not the HTTP request above.
Each item in the nonempty `scenarios` list needs a `scenario` name and a nonempty `steps` list.
Stages follow `Given`, `When`, `Then` order. Stages can repeat.
Every scenario starts with `navigate`. The converter does not infer a URL from `base_url`.

| Action | Required fields beyond `stage` and `action` | Behavior |
| --- | --- | --- |
| `navigate` | `value` | Open an absolute HTTP or HTTPS URL |
| `fill` | `by`, `target`, `value` | Clear the field and enter text |
| `click` | `by`, `target` | Wait for the element and click it |
| `select` | `by`, `target`, `value` | Select an option by value |
| `assert_url` | `value` | Match the exact absolute HTTP or HTTPS URL |
| `assert_text` | `value` | Find a substring in the visible body text |

Allowed `by` values are `id`, `name`, `css`, `xpath`, `link_text`, and `partial_link_text`.
Only actions with `value` accept the optional boolean `defaulted`. When true, it adds `# ATLAS DEFAULT` to the script.
The converter rejects unknown keys and empty strings.

## Generated scripts

Each test case produces [one Python module](tests/fixtures/golden/happy_path.py) for Python 3.10+ and Selenium 4.6+.
Each scenario has a function that takes a driver. Names use ASCII characters, with `scenario` as the fallback.
Duplicate names get `_2`, `_3`, and so on. Names that conflict with imports or built-ins get `_scenario`.

The output uses four spaces, LF line endings, and one final newline. It contains no timestamps, local paths, or random IDs.
The converter either returns a complete script or raises `ConversionError`. It never skips steps or returns `partial`.

When you run the script, it starts a fresh Chrome session for each scenario. Set `HEADLESS=false` to show the browser.
The script continues after assertion failures, stops on unexpected exceptions, and exits with code `1` on failure.
Progress messages include the scenario number, step number, action, and result (`PASS`, `FAIL`, or `ERROR`).

## Authentication profiles

For a protected page, send `auth_profile` with an absolute HTTP or HTTPS `login_url` and a nonempty `credentials` map.
Keys identify form fields. Use `id:`, `name:`, `css:`, or `xpath:` prefixes. For a plain key, the login helper tries name before ID.

| Optional field | Behavior when present | Behavior when absent |
| --- | --- | --- |
| `submit_selector` | Wait for the button and click it | Press Enter in the last credential field |
| `success_indicator` | Wait for an element that appears after sign-in | Treat a visible password field on the login URL as rejection |

Both optional selectors require a prefix. Page capture and generated scripts use a 10-second login timeout.
The service signs in before live page capture. The script signs in again for each scenario.

The script contains the login URL and selectors, not credential values.
Set the environment variables listed in its header before execution.
The script converts each selector to uppercase, replaces runs of non-alphanumeric characters with `_`, and prepends `ATLAS_AUTH_`.
For example, `id:email` becomes `ATLAS_AUTH_ID_EMAIL`. Collisions get `_2`, `_3`, and so on.

## Errors

Service errors include an `error` object. For example:

```json
{
  "error": {
    "code": "invalid_input",
    "message": "Input must be a JSON object.",
    "step_index": null,
    "field": "input"
  }
}
```

`step_index` starts at 1. Scenario or global errors use `null`. A field path can include zero-based indices, such as `scenarios[0].steps[2].target`.
An invalid profile returns HTTP `422`. A rejected target login returns `auth_failed` (HTTP `502`).
If conversion of model output fails, the route returns HTTP `502`.

Conversion codes include `invalid_input`, `missing_field`, `unsupported_action`, `unsupported_locator`, `invalid_stage_order`,
`empty_steps`, `empty_scenarios`, `missing_navigation`, and `invalid_url`.
Keep [service errors](src/testgen/errors.py) and [Laravel messages](../web/app/Services/Generator/ErrorCopy.php) in sync.

## Tests and code quality

Run these commands from `generator-service/`:

| Command | Purpose |
| --- | --- |
| `uv run pytest` | Run unit and integration tests |
| `uv run pytest tests/unit/test_codegen_golden.py` | Compare generated scripts and errors with expected results |
| `uv run ruff check .` | Check code quality |
| `uv run ruff format --check .` | Check formatting |

[Unit tests](tests/unit/) cover model responses, validation, authentication, and API behavior.
[Integration tests](tests/integration/) run Chrome against local pages. Browser tests can skip if Chrome is unavailable.

For new conversion cases, add a JSON input and its expected `.py` or `.error.json` file to [the golden fixtures](tests/fixtures/golden/).
Tests compare scripts byte for byte and errors by object equality.
After an intentional output change, regenerate expectations instead of editing them by hand. Review the diff:

```sh
uv run python tests/regenerate_golden.py
git diff tests/fixtures/golden
```
