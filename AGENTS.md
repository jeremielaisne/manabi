# AGENTS.md — Manabi

## 1. Project overview

Manabi is a personal educational application for organizing learning content and exercises.

Current stack:
- Symfony 7.4 LTS
- PHP 8.4
- Doctrine ORM
- SQLite
- Twig
- Stimulus
- AssetMapper
- Docker and Docker Compose
- PHPUnit 13

The repository is hosted at: https://github.com/jeremielaisne/manabi

`AGENTS.md` is part of the project instructions and must be versioned with the repository.

PHP 8.4 is the project target and is the version used by Docker and GitHub Actions CI. The current `app/composer.json` requirement is `php: >=8.2`; this is a lower Composer minimum and does not change the PHP 8.4 project target. Do not change `composer.json` solely to make its constraint match this note without an explicit request.

## 2. Repository layout

Important paths:
- `compose.yaml`: Docker Compose configuration at the repository root.
- `app/compose.yaml` and `app/compose.override.yaml`: alternative Docker Compose configuration using PostgreSQL.
- `app/`: Symfony application root.
- `app/src/`: application source code.
- `app/tests/`: PHPUnit tests.
- `app/phpunit.dist.xml`: PHPUnit configuration.
- `.github/workflows/ci.yml`: GitHub Actions CI workflow at the repository root.
- `app/Makefile`: Makefile located inside the Symfony application directory.
- `app/docs/`: project documentation.

The PHP container service is named `php`, and its working directory is `/app`.
The Docker volume maps the repository's `app/` directory to `/app` in the container.

The root `compose.yaml` is the reference configuration and uses SQLite. The files under `app/` provide an alternative configuration using PostgreSQL. Before running any Docker Compose command, verify which Compose file or files that command will load; the configuration differs depending on the working directory and explicitly selected files.

When inspecting or changing project structure, verify these paths against the current checkout rather than assuming they have not changed.

## 3. Domain model and relationships

The current entity hierarchy is:

`LearningDomain → Subject → Course → Lesson → Exercise`

Each child belongs to one mandatory parent at the database level.

Important relationship rules:
- Parent collections use cascade persist for newly added children.
- Do not introduce cascade remove or `orphanRemoval: true` without discussing the domain consequences first.
- Children may be moved from one parent to another.
- Relationship setters synchronize both sides: remove the entity from its previous parent's collection and add it to the new parent's collection.
- Setters should be idempotent: assigning the current parent again must not duplicate collection entries or cause unnecessary work.
- PHP properties/getters may be nullable while an entity is being constructed, even if the database relationship is non-nullable. Do not change these types mechanically without checking entity lifecycle and form usage.
- The existing `removeSubject()`, `removeCourse()`, `removeLesson()` and `removeExercise()` methods have historically been no-ops because the relationships are mandatory. Do not claim that they delete entities. Revisit their semantics explicitly before changing them.

Before changing entity relationships, inspect both sides of the association, owning/inverse side mappings, database nullability, collection synchronization, and existing tests.

## 4. Forms and data transformation

- `Subject` requires a `LearningDomain`; its form must expose the required `learningDomain` selection.
- `Exercise` stores `choices` and `correctAnswer` as PHP arrays.
- The `ExerciseType` form converts JSON textareas to and from arrays using model transformers.
- JSON arrays and JSON objects are accepted; JSON objects are converted to associative PHP arrays.
- JSON strings, numbers, and booleans supplied as the whole value are unsupported and should produce form transformation errors rather than silently becoming empty arrays.
- Empty textarea input maps to an empty PHP array.
- When changing a transformer, add tests for valid input, invalid JSON, unsupported JSON values, and empty input.

Always inspect the current implementation before relying on this description; it records established design intent, not a substitute for checking the code.

## 5. Development environment and commands

Run Symfony and PHPUnit commands inside the PHP container from the repository root.

Examples:

```bash
# Start the containers
docker compose up -d

# Open a shell in the PHP container
docker compose exec php sh

# Check Symfony container configuration
docker compose exec php php bin/console lint:container

# Validate Doctrine mappings and database schema
docker compose exec php php bin/console doctrine:schema:validate

# Preview schema changes; inspect the SQL before considering any migration/update
docker compose exec php php bin/console doctrine:schema:update --dump-sql

# Run the PHPUnit suite
docker compose exec php php bin/phpunit

# Run one test file
docker compose exec php php bin/phpunit tests/Entity/EntityRelationshipTest.php
```

The PHP container uses `/app` as its working directory, which is the mounted Symfony application directory.

Composer is available in the PHP container. For example:

```bash
docker compose exec php composer install
docker compose exec php composer validate
```

A Makefile exists at `app/Makefile`, not at the repository root. Check its targets before using them. In particular:
- `install` runs build/start/dependency installation steps.
- The `fixtures` target loads Doctrine fixtures and may purge existing database contents.
- The `composer` target has historically displayed Composer help rather than installing dependencies.

Do not assume Makefile targets or documentation commands are correct without checking their current definitions.

## 6. Tests and continuous integration

- PHPUnit configuration: `app/phpunit.dist.xml`.
- Tests directory: `app/tests/`.
- The test bootstrap is `app/tests/bootstrap.php`.
- The GitHub Actions workflow is `.github/workflows/ci.yml`.
- The CI workflow has previously run Composer installation, PHP syntax checks, and PHPUnit.

When changing application behavior:
1. Add or update focused PHPUnit tests.
2. Run the relevant test file locally.
3. Run the full PHPUnit suite when practical.
4. Check PHP syntax and relevant Symfony lint commands.
5. Ensure the CI workflow still passes.

Do not claim that CI passes unless the current workflow run has actually been checked.

## 7. Security and configuration

- Never commit real secrets, credentials, API keys, tokens, or production configuration.
- Keep local environment overrides in ignored files such as `.env.local` or `.env.dev.local`.
- The committed `APP_SECRET` value in `.env` must remain a placeholder, not a real secret.
- Do not print secret values in logs, reports, commits, or responses.
- Do not reuse a secret that has been exposed in Git history.
- The application has historically had no authentication configured and its routes were publicly accessible. Treat this as acceptable only for a private/local deployment. Before any public deployment, assess authentication, authorization, CSRF protection, validation, and exposure of user data.
- Never assume that a local-only application is safe to expose publicly.

## 8. Database safety

The application currently uses SQLite through Docker Compose.

- Do not delete, overwrite, reset, or seed the database unless the user explicitly approves it.
- Treat fixture loading as potentially destructive.
- Prefer read-only inspection first.
- Never run `doctrine:schema:update --force` automatically.
- If schema changes are needed, show the proposed SQL and explain the consequences before applying them.
- Preserve existing user data unless explicitly instructed otherwise.

## 9. Coding and architecture guidelines

- Follow the existing Symfony and PHP conventions in the repository.
- Prefer small, focused changes over broad refactors.
- Use clear names and explicit types where they improve correctness.
- Keep business rules in appropriate domain/application layers rather than duplicating them in controllers and templates.
- Avoid adding dependencies unless there is a clear benefit.
- Do not introduce a new architectural pattern or abstraction without explaining why it is needed.
- Keep the existing stack (Twig, Stimulus, AssetMapper, Doctrine, SQLite) unless a change is deliberately discussed.
- Do not add authentication, deployment infrastructure, queues, or external services without an explicit requirement.

## 10. Working method for coding agents

Follow this workflow for every task:

1. **Inspect first.** Read the relevant files and nearby tests before proposing a change.
2. **Summarize.** Explain the issue, the affected files, and the proposed solution.
3. **Avoid assumptions.** If requirements or domain behavior are unclear, ask one focused question instead of guessing.
4. **Make focused changes.** Do not reformat or rewrite unrelated files.
5. **Protect data.** Do not run destructive commands or alter the database without explicit approval.
6. **Test.** Run the narrowest relevant test first, then broader checks when appropriate.
7. **Report honestly.** List files changed, commands run, test results, and any remaining risks. Distinguish checks that passed from checks that were not run.
8. **Do not commit or push** unless the user explicitly asks.

For audit tasks, begin with read-only inspection. Do not modify files until the findings and proposed changes have been presented and approved.

## 11. Communication

The user is learning and prefers incremental, explained steps.

- Explain why a change is recommended, not just what to type.
- Prefer one logical task at a time.
- Avoid overwhelming the user with a long list of simultaneous actions.
- Provide exact commands and identify the directory from which they should be run.
- Do not claim to have inspected GitHub, run commands, or verified CI unless those actions were actually performed.
