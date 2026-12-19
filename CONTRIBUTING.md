# Contributing to ATLAS

Start with a GitHub issue that describes the change and how to verify it.
Keep each pull request focused on one task so a teammate can review it against the acceptance criteria.

## Getting started

Follow the [local setup guide](README.md#run-locally) to run ATLAS with or without Docker.
Then use the guide for the part of the project you plan to change:

| Area | Guide |
| --- | --- |
| Web application, database, and Console | [Web development](web/README.md) |
| Page capture, model requests, and Python scripts | [Generator development](generator-service/README.md) |
| End-to-end scenarios | [Browser tests](bdd/README.md) |

## Development workflow

1. Choose an issue and confirm the expected behavior with the team.
2. Create a branch from the latest `dev`.
3. Make the change and run the relevant checks.
4. Open a pull request against `dev` and request a teammate's review.
5. After approval, merge the task into `dev`. Test the full feature there before merging it into `main`.
6. Verify the feature on `main` before closing the parent issue.

## Issue management

- **Feature:** Use the [feature template](.github/ISSUE_TEMPLATE/feature.md) for a user story and its Gherkin acceptance criteria.
- **Task:** Use the [task template](.github/ISSUE_TEMPLATE/task.md) for design, frontend, or backend work. Link the parent feature and include the relevant design or API contract.
- **Bug:** Describe the environment, steps to reproduce, expected result, and actual result. Include a small example or screenshot when useful.

Use the task's GitHub issue number for the branch and pull request.
For example, if task `#42` belongs to feature `F07`, use `42` for the task branch.

## Branching strategy

Feature branches merge into `dev`. The team merges integrated changes from `dev` into `main`.
Name feature branches `feature/<issue#>-<role>-<name>`. Use a short, lowercase description with hyphens.

For example, to start frontend task `#42` from a clean working tree:

```sh
git switch dev
git pull --ff-only origin dev
git switch -c feature/42-fe-test-history
```

For other changes, use a descriptive prefix such as `fix/45-be-invalid-url` or `docs/46-local-setup`.

## Commit guidelines

Use `<type>(<scope>): <description>`. The scope is optional.
Write a short English instruction that describes one logical change.

```text
feat(web): add test history
fix(generator): reject empty scenario URLs
test(bdd): cover failed sign-in
docs: clarify local setup
```

## Coding standards

- **Web:** Follow nearby Laravel code. Use PHP type declarations and keep migrations compatible with SQLite and PostgreSQL.
- **Generator:** Use Python type annotations. Keep script output deterministic for the same validated steps.
- **Browser tests:** Write scenarios in terms of user behavior. Reuse existing steps and isolate test data.

If you change the generator API, update the Laravel client and the [API reference](generator-service/README.md#api-reference) together.
For each new error code, add a message to [ErrorCopy.php](web/app/Services/Generator/ErrorCopy.php) and test it.
For a new script action, update validation, code generation, expected scripts, and the [in-app documentation](web/resources/views/docs.blade.php).

## Testing guidelines

Run commands from the directory in the first column. Start with the smallest test that covers the change.
For a bug fix, reproduce the failure before the fix and confirm that the same test passes afterward.

| Directory | Command | Purpose |
| --- | --- | --- |
| `web/` | `php artisan test --compact tests/Feature` | Test web workflows with simulated generator responses |
| `web/` | `vendor/bin/pint --dirty --format agent` | Format changed PHP files |
| `generator-service/` | `uv run pytest` | Test extraction, validation, and generated scripts |
| `generator-service/` | `uv run ruff check .` | Check Python code quality |
| `generator-service/` | `uv run ruff format --check .` | Check Python formatting |
| `bdd/` | `npm test` | Run browser scenarios after [test setup](bdd/README.md#local-setup) |

If script output changes intentionally, [regenerate the expected files](generator-service/README.md#tests-and-code-quality) and review the diff.
Do not edit generated expectations by hand.
For documentation changes, verify local links, examples, and the Markdown preview.

## Pull requests

Target `dev` and request a review from at least one teammate.
Include the task number, the reason for the change, and the checks you ran. For example:

```text
Closes #42

Show the most recent test cases first in Test History.

Verified: The history test passes for empty and populated accounts.
Not run: Browser tests. The model provider was unavailable.
```

Attach screenshots for interface changes. Describe any new environment variables or database migrations.
Resolve review comments before merging. After the merge, confirm that the task issue is closed.

## Definition of done

**For a task:**

- [ ] The change meets the parent feature's acceptance criteria for this task.
- [ ] The role-specific checks in the task template pass.
- [ ] Relevant tests and formatting checks pass.
- [ ] A teammate approves the pull request.
- [ ] The documentation reflects the change.

**For a feature:**

- [ ] All related tasks are closed.
- [ ] Every Gherkin scenario passes end to end on `main`.
- [ ] The team accepts the demonstration.
- [ ] No critical bugs remain open.
- [ ] The team updates the README or other documentation as needed.

## Security

Keep API keys, credentials, and local `.env` files out of commits.
Use placeholders in examples. Remove secrets and personal data from screenshots, logs, and browser traces before sharing them.
