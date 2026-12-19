# ATLAS web application

[ATLAS overview](../README.md) · [Generator API](../generator-service/README.md#api-reference) · [Browser tests](../bdd/README.md)

The Laravel application manages accounts, test cases, authentication profiles, and generated scripts.
It serves the Console and stores the test history. Only Laravel calls the generator.

## Local development

For a fresh clone, follow the [local setup](../README.md#run-locally).
The [setup without Docker](../README.md#without-docker) uses PHP 8.5 with SQLite, Composer, Node.js 22, and npm.
Run the commands below from `web/` unless a section specifies another directory.

After setup, use `composer run dev` to start the development server and Vite.
For script generation, also [start the generator](../generator-service/README.md#local-development).
For a build without the Vite development server, run `npm run build`.

## Environment variables

Use [`.env.example`](.env.example) as the starting point for `web/.env`.
Keep the same `APP_KEY` for an existing database. Laravel uses it to decrypt saved credentials.

| Variable | Purpose |
| --- | --- |
| `APP_KEY` | Application encryption key |
| `APP_URL` | Public address of the web application |
| `DB_CONNECTION` | `sqlite` locally or `pgsql` for PostgreSQL |
| `DB_DATABASE` | Optional absolute path to a local SQLite file |
| `GENERATOR_SERVICE_URL` | `http://127.0.0.1:8001` without Docker or `http://generator:8001` inside Compose |
| `GENERATOR_SERVICE_KEY` | Same secret as `SERVICE_API_KEY` in the generator |
| `GENERATOR_SERVICE_TIMEOUT` | Maximum wait for script generation, normally 180 seconds |
| `GENERATOR_SCENARIO_TIMEOUT` | Maximum wait for scenario URL suggestions, normally 30 seconds |

## Project structure

| Path | Contents |
| --- | --- |
| [routes/web.php](routes/web.php) | Browser routes |
| [app/Http/Controllers/](app/Http/Controllers/) | Request handlers |
| [app/Models/](app/Models/) | Database models |
| [app/Services/Generator/](app/Services/Generator/) | Generator requests, responses, and error messages |
| [resources/views/](resources/views/) | Blade templates, including the Console and user documentation |
| [database/migrations/](database/migrations/) | Database schema changes |

## Generator integration

The clients send `X-Service-Key` with each request to the [generator API](../generator-service/README.md#api-reference).

- `ScenarioUrlClient` suggests starting URLs when the criteria or base URL changes. If the request fails, the existing table stays intact.
- `GeneratorClient` requests the validated scenarios and Python script.
- `LlmTestClient` tests the model connection from Profile Settings.

If the generator adds an error code, add a user message to [ErrorCopy.php](app/Services/Generator/ErrorCopy.php) and a test for it.

## Database and tests

After you pull new migrations, run `php artisan migrate`. Keep migrations compatible with SQLite and PostgreSQL.
Feature and unit tests use an in-memory SQLite database. Feature tests simulate generator responses.

| Command | Purpose |
| --- | --- |
| `php artisan test --compact tests/Feature` | Run web workflows without a live generator |
| `php artisan test --compact tests/Unit` | Run unit tests |
| `vendor/bin/pest tests/Integration` | Test both services with a working model API key |
| `vendor/bin/pint --dirty --format agent` | Format changed PHP files |

For integration tests, start both Compose services first and set the `GENERATOR_E2E_*` values in `web/.env`.
Use `http://web:8000/register` as the target that the generator opens from its container.
The full `php artisan test` command also runs the Demo suite. Build assets first and make Chrome and uv available.

## Docker

Run Compose commands from the repository root.

**Local:** Follow the [Docker quick start](../README.md#with-docker).
The [override](../compose.override.yaml) mounts `web/.env` read-only and uses SQLite.
The host exposes the web application on port `8000` and the generator on port `18001`.

**Production:** Select only [compose.yaml](../compose.yaml) to exclude the local override:

```sh
docker compose -f compose.yaml up --build -d
```

Set `APP_KEY`, `APP_URL`, `DB_URL`, `SERVICE_API_KEY`, and `KENARI_API_KEY` in the root `.env`.
For Google sign-in, also set `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, and `GOOGLE_REDIRECT_URI`.
Compose passes `SERVICE_API_KEY` to both services. The production image includes the built assets.
Route public traffic through a reverse proxy to `web:8000`. Both service ports stay inside the Compose network.
