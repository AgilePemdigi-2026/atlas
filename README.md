# ATLAS

**Automated Test Case Generation with LLM-Assisted Selenium Scripting**

ATLAS turns user stories and Gherkin scenarios into Python scripts that test web applications with Selenium.
You provide the expected behavior and the target pages. ATLAS generates a script that you can review, download, and run.

[Open ATLAS](https://atlas-op.caiis.ai.id/) · [Run locally](#run-locally) · [See an example](#example-from-scenario-to-script)

![ATLAS Console with a generated Selenium script](artifacts/UI/Console%20%28Generated%20Script%29.png)

## Project objective

A requirement can say “select the admin role” without identifying the field on the page.
To automate that step, a tester needs to find the field, select the right value, and verify the result.

ATLAS explores how a large language model (LLM) can help translate those requirements into browser actions.
The model interprets the story. ATLAS checks the proposed actions against the page and uses fixed rules to produce Python code.
This lets a reviewer compare the original scenario, the selected page elements, and the resulting script.

## How to generate a test

1. Sign in and create a test case in the Console.
2. Enter a title, a user story, and one or more `Given`, `When`, `Then` scenarios.
3. Review the URL for each scenario. If several scenarios start on the same page, enter a base URL first.
4. If the target application requires sign-in, configure its authentication details.
5. Select **Generate Test**. Review the script and download the Python file.
6. Run the file against the target application. A generated script alone does not confirm that the test passes.

ATLAS supports navigation, text entry, clicks, option selection, URL checks, and text checks.
You can revisit earlier test cases in the test history or configure your own model API key.

## Example: from scenario to script

**User story:** As an administrator, I want to select my role at sign-in so I can access the admin dashboard.

```gherkin
Scenario: Login berhasil
  Given I am on the login page
  When I enter "user@example.test" in the email field
  And I select "admin" from the role list
  And I click the submit button
  Then the URL should be "https://example.test/dashboard"
  And I should see "Welcome"
```

This example illustrates the repository's [sample test steps](generator-service/tests/fixtures/golden/happy_path.json).
The sample page uses `email` and `role` as field IDs. The [expected Python script](generator-service/tests/fixtures/golden/happy_path.py) contains these lines:

```python
element_2 = wait_for(driver, By.ID, "email")
element_2.clear()
element_2.send_keys("user@example.test")

print("[ATLAS] scenario 1 step 3: select", flush=True)
element_3 = wait_for(driver, By.ID, "role")
Select(element_3).select_by_value("admin")
```

`example.test` is a placeholder. To try the scenario, use a page that the generator can reach and adapt the steps to its form.

## Architecture

The browser talks only to the web application. The web application stores test cases and calls the generator through an internal API.
The generator reads the target page, interprets the scenario, and returns the validated steps and script.

| Component | Technology | Responsibility |
| --- | --- | --- |
| [Web application](web/) | Laravel, PHP, Blade, Tailwind CSS, Vite | Accounts, Console, test history, and downloads |
| [Generator](generator-service/) | Python, FastAPI, Chrome, Selenium | Page inspection, step validation, and script generation |
| Language model | Kenari or a user-configured provider | Interpret scenarios and suggest actions |
| Database | SQLite locally, PostgreSQL in production | Store application data for the web service |
| [Browser tests](bdd/) | Playwright, Gherkin | Test ATLAS through its web interface |

## Run locally

Choose how to run ATLAS:

- [Without Docker](#without-docker): Run the web application and generator in separate terminals.
- [With Docker](#with-docker): Start both services with Docker Compose.

Both options require Git and a model API key for script generation.
First, clone the repository and copy the example settings:

```sh
git clone https://github.com/AgilePemdigi-2026/atlas.git
cd atlas
cp web/.env.example web/.env
cp generator-service/.env.example generator-service/.env
```

### Configure the services

Generate an application key and a separate shared secret. If you have OpenSSL, use these commands:

```sh
openssl rand -base64 32
openssl rand -hex 32
```

Edit the two local files. Keep the keys private.

| File | Variable | Value |
| --- | --- | --- |
| `web/.env` | `APP_KEY` | `base64:` followed by the first command's output |
| `web/.env` | `APP_URL` | `http://127.0.0.1:8000` |
| `web/.env` | `GENERATOR_SERVICE_KEY` | The second command's output |
| `generator-service/.env` | `SERVICE_API_KEY` | The same value as `GENERATOR_SERVICE_KEY` |
| `generator-service/.env` | `KENARI_API_KEY` | Your Kenari API key for the default provider |

### Without Docker

Install PHP 8.5 with SQLite support, Composer, Node.js 22 with npm, Python 3.14, uv, and Chrome.
In `web/.env`, keep `DB_CONNECTION=sqlite` and `GENERATOR_SERVICE_URL=http://127.0.0.1:8001`.

In the first terminal, start the generator from the repository root:

```sh
cd generator-service
uv sync
uv run uvicorn testgen.main:app --host 127.0.0.1 --port 8001
```

Open the [generator health endpoint](http://127.0.0.1:8001/health). Leave the generator running.

In a second terminal, start from the repository root. Prepare the web application once:

```sh
cd web
composer install
touch database/database.sqlite
php artisan migrate
npm install
npm run build
```

Start the web application from `web/`:

```sh
php artisan serve --host=127.0.0.1 --port=8000
```

Open [ATLAS](http://127.0.0.1:8000). To test ATLAS itself, use `http://127.0.0.1:8000` as the target base URL.
To stop both services, press `Ctrl+C` in each terminal.

### With Docker

From the repository root, run:

```sh
docker compose up --build
```

The [local Compose configuration](compose.override.yaml) uses SQLite and runs the database migrations at startup.
Open the [web application](http://127.0.0.1:8000) and check the [generator health endpoint](http://127.0.0.1:18001/health).

The generator opens target pages from inside its container. To test ATLAS itself, use `http://web:8000` as the target base URL.
Inside the generator, `127.0.0.1` refers to the generator itself.

To stop the services, run `docker compose down` from the repository root.

## Testing

These suites test ATLAS itself. Run each command from the indicated directory with its development dependencies installed.

| Directory | Command | Coverage |
| --- | --- | --- |
| `web/` | `php artisan test --compact tests/Feature` | Web workflows with simulated generator responses |
| `generator-service/` | `uv run pytest` | Generator behavior, validation, and script output |
| `bdd/` | `npm test` | Browser scenarios against a running application |

The generator tests compare output with [expected scripts](generator-service/tests/fixtures/golden/).
For a fixed set of validated steps, the generated script must match the expected file byte for byte.

## Documentation and contributors

- [Web development](web/README.md) and [Docker configuration](web/README.md#docker)
- [Generator API, validation rules, and script format](generator-service/README.md)
- [Browser test setup](bdd/README.md) and [scenarios](bdd/features/)
- [Interface screenshots](artifacts/UI/)
- [Project contributors and commit history](https://github.com/AgilePemdigi-2026/atlas/graphs/contributors)
