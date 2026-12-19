# ATLAS browser tests

These tests cover two scenarios for each of the eight user stories in the
[ATLAS SRS](https://docs.google.com/document/d/1pJKMQxLi_52b75DlL6zShPA3gaxZJd4VLuTbW9zxylY/edit?tab=t.0).
The nine feature files preserve the English Gherkin in **User Story Scenario**.
US05 has separate headings for Test History and Review Test Case Script.

## Local setup

Use an isolated database. The scenarios create accounts and test cases that
remain in the database after the run. Each scenario uses a unique address
under `example.test`.

1. Install the dependencies for [web](../web/README.md) and the
   [generator](../generator-service/README.md). Set the same service key in
   `web/.env` (`GENERATOR_SERVICE_KEY`) and `generator-service/.env` (`SERVICE_API_KEY`).
2. From `generator-service/`, start the generator with a working LLM configuration:

   ```sh
   uv run uvicorn testgen.main:app --host 127.0.0.1 --port 8001
   ```

3. From `web/`, build the assets and start a test server. On Linux, use
   multiple workers so the generator can visit `/register` during generation.

   ```sh
   npm run build
   export DB_CONNECTION=sqlite
   export DB_DATABASE="$(mktemp --suffix=.sqlite)"
   export GENERATOR_SERVICE_URL=http://127.0.0.1:8001
   php artisan migrate
   PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8000 -t public
   ```

4. From `bdd/`, install the browser and run the suite:

   ```sh
   npm ci
   npx playwright install chromium
   npm test
   ```

`BDD_BASE_URL` defaults to `http://127.0.0.1:8000`. `BDD_TARGET_URL` defaults
to `/register` on that host. The generator must be able to open the target.
TC07 uses the configured LLM provider and checks the downloaded Python file.
TC08 starts a temporary local provider that returns HTTP 503. Run the generator
and the tests on the same host so they share `127.0.0.1`.

## Commands

| Command in `bdd/` | Purpose |
| --- | --- |
| `npm test -- --list` | Generate and list the 16 tests without a browser run. |
| `npm test -- --grep @US05` | Run the two review scenarios. |
| `npm test -- --grep @TC08` | Run only the provider outage scenario. |
| `npm run test:headed` | Show Chromium during the run. |
| `npm run report` | Open the last HTML report. |

The report is in `playwright-report/`. Failure screenshots and traces are in `test-results/`.

## Traceability

| SRS section | Story | First scenario | Second scenario |
| --- | --- | --- | --- |
| 4.1 | US01 Register | TC01 Register Success | TC02 Failed Register (email already registered) |
| 4.2 | US02 Login | TC03 Login Success | TC04 Failed Login (invalid credentials) |
| 4.3 | US03 Logout | TC05 Logout Successfully from Profile Page | TC06 Access Protected Page after Logout |
| 4.4 | US04 Generate Test Case Script | TC07 Successful Script Generation | TC08 Failed Generate (LLM service unavailable) |
| 4.5 | US05 Review Test Case Script | TC09 View Test History | TC10 Review Test Case without Generated Script |
| 4.6 | US06 Access Docs | TC11 Access Documentation without Login | TC12 Access Documentation as an Authenticated User |
| 4.7 | US07 Change Profile | TC13 Update Profile Successfully | TC14 Update Profile with Existing Email |
| 4.8 | US08 Use BYOK | TC15 Save LLM Configuration Successfully | TC16 Save Configuration without API Key |

Both documentation scenarios expect success. Each other story has one
positive and one negative scenario.

## SRS to application mappings

| SRS wording | Browser action or expected result |
| --- | --- |
| `Register`, `Login` | `Create account`, `Sign in` |
| `/dashboard` | `/console` with the test case form |
| `Akun anda berhasil terdaftar` | `Your account has been created successfully.` |
| `Email sudah terdaftar` | `This email address is already registered.` |
| `Email atau password salah` | `The email address or password is incorrect.` |
| `Test Case`, `Generate` | Create a case in the Console, save the story, confirm the scenario URL, then click `Continue & Generate`. |
| `Proses generate gagal, layanan tidak tersedia` | `Test generation failed because the service is unavailable.` |
| `Scenario` tab | `Scenario URL` |
| `API / Integrations` | Profile → Settings → LLM configuration |

TC02 fills the other required fields with valid values to isolate the duplicate
email error. TC15 uses a dummy key and checks persistence without contacting a provider.
