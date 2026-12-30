# Manabi – Development Guide

## 1. Introduction

This guide describes the current project layout and development workflow, then separates conventions already visible in the code from recommendations for future work.

## 2. Repository and Application Structure

The repository root contains the reference Docker Compose file and Docker build context. The Symfony application itself is in `app/`:

```text
manabi/
├── .github/
│   └── workflows/ci.yml
├── docker/
│   └── php/Dockerfile
├── compose.yaml                 # Reference Compose configuration; SQLite
├── README.md
└── app/                         # Symfony project root, mounted as /app
    ├── assets/
    │   ├── controllers/
    │   └── styles/
    ├── config/
    ├── docs/
    ├── migrations/
    ├── public/
    ├── src/
    │   ├── Controller/
    │   ├── DataFixtures/
    │   ├── Entity/
    │   ├── Form/
    │   └── Repository/
    ├── templates/
    ├── tests/
    ├── .env
    ├── Makefile
    ├── composer.json
    └── phpunit.dist.xml
```

There is no `app/src/Service/` directory at present. The alternative PostgreSQL Compose files are `app/compose.yaml` and `app/compose.override.yaml`; they are not the reference configuration used by the commands below.

## 3. Development Environment and Commands

Run the commands in this guide from the repository root (`manabi/`). Specify the root Compose file explicitly so the working directory cannot select the alternative files under `app/`.

Start the reference environment:

```bash
docker compose -f compose.yaml up -d
```

The root Compose configuration requires an external Docker network named `proxy` and uses SQLite. The PHP service is named `php`; its working directory is `/app`, which is the mounted `app/` directory.

The Makefile is at `app/Makefile`, not at the repository root. To use its targets from the repository root, specify its path:

```bash
make -f app/Makefile help
make -f app/Makefile console
make -f app/Makefile terminal
```

Do not change into `app/` before invoking these Makefile targets: they run `docker compose` without an explicit file and would then select the PostgreSQL configuration under `app/`.

Install dependencies directly in the PHP container:

```bash
docker compose -f compose.yaml exec php composer install
```

The Makefile's `composer` target runs Composer without arguments and displays its help; it does not install dependencies. Its `install` target builds the image, starts the services, and runs `composer install`:

```bash
make -f app/Makefile install
```

## 4. Current Application Organization

The current domain hierarchy is `LearningDomain → Subject → Course → Lesson → Exercise`.

- **Controllers** in `app/src/Controller/` handle requests, process forms, use repositories and Doctrine's entity manager, and render Twig templates.
- **Entities** in `app/src/Entity/` define Doctrine attributes, properties, and relationship methods.
- **Form Types** in `app/src/Form/` define the current entity forms. `ExerciseType` uses model transformers to convert JSON textareas to PHP arrays.
- **Repositories** in `app/src/Repository/` extend Doctrine's `ServiceEntityRepository`. They currently contain the standard repository setup and no custom query methods.
- **Twig templates** in `app/templates/` render pages and reusable form fragments. `base.html.twig` provides the shared layout.
- **Stimulus controllers** in `app/assets/controllers/` implement the current browser interactions, including the exercise choice interaction.
- **Assets** are managed by Symfony AssetMapper from `app/assets/`.
- **Fixtures** in `app/src/DataFixtures/` provide initial learning domains and subjects. Loading fixtures may purge existing data.
- **Tests** are in `app/tests/`; PHPUnit is configured by `app/phpunit.dist.xml`.

There is currently no application service layer. Keeping the CRUD flow in controllers is the existing implementation; moving reusable or complex business rules into services is a future option when those rules appear.

## 5. Coding Conventions

### PHP and Symfony

Current code uses typed method parameters and return types in entities and controller actions, Symfony route attributes, dependency injection for repositories and the entity manager, and Doctrine attribute mappings. The project does not currently configure a PHP coding-standard or static-analysis tool, so formatting and analysis rules are not automatically enforced.

For new code, keep methods focused, use clear names and explicit types, and follow PSR-12 as a project recommendation. Avoid presenting that recommendation as an automated check until a tool is configured.

Keep controller actions focused on request coordination. Use Form Types for request fields and repositories for database queries. Add a service only when a reusable or substantial application rule needs a clear home; do not create a service layer solely to match a directory diagram.

### Forms and Validation

Symfony Form Types currently define fields and handle form transformation. The application controllers call `handleRequest()` and check `isSubmitted()` and `isValid()` before persistence.

Explicit validation constraints are not currently defined on the entities or Form Types. When adding validation, define the rules that match the domain (for example, required titles, valid positions, and exercise answer structure) and cover important behavior with tests. Do not assume a field's HTML `required` attribute replaces server-side validation.

### Doctrine

The child side owns each required `ManyToOne` relationship; parent collections are inverse `OneToMany` relationships with cascade persist. Relationship setters synchronize both sides and allow a child to move to another parent. The existing parent `remove…()` methods are no-ops; they do not delete or detach children.

Do not add cascade remove or orphan removal without an explicit decision about what should happen to educational content. Review both sides of an association, database nullability, collection synchronization, and existing tests before changing a mapping.

When mappings change, generate and review a migration before applying it. Run the following from the repository root, using the reference Compose file:

```bash
docker compose -f compose.yaml exec php php bin/console make:migration
docker compose -f compose.yaml exec php php bin/console doctrine:migrations:migrate
docker compose -f compose.yaml exec php php bin/console doctrine:schema:validate
```

Never use `doctrine:schema:update --force` as an automatic replacement for a reviewed migration. Consider existing data when reviewing migration SQL.

### Twig and JavaScript

Twig templates should remain focused on presentation, reuse the shared base layout, and retain context-appropriate escaping. Keep application rules out of templates.

Stimulus is used for browser interactions. Keep controllers focused on those interactions. If a rule must be trusted for persisted results or other server-side behavior, enforce it on the server as well as in the browser.

## 6. Tests and Quality Checks

The current PHPUnit suite contains `app/tests/Entity/EntityRelationshipTest.php`, which checks relationship synchronization, reassignment, and idempotence. It does not currently contain form, controller, or database integration tests.

Run the full suite from the repository root:

```bash
docker compose -f compose.yaml exec php php bin/phpunit
```

Run the existing relationship test by itself:

```bash
docker compose -f compose.yaml exec php php bin/phpunit tests/Entity/EntityRelationshipTest.php
```

The Makefile's `lint` target checks the Symfony container and Twig templates; it does not run a PHP style checker or static analyzer:

```bash
make -f app/Makefile lint
```

The current GitHub Actions workflow at `.github/workflows/ci.yml` installs Composer dependencies, checks PHP syntax under `src/` and `tests/`, and runs PHPUnit. It does not currently run the Makefile lint target, schema validation, a style checker, or static analysis. Do not claim that CI passed without checking a workflow run.

When adding behavior, add focused tests for the behavior and run the relevant test first, then the full suite when practical. Keep test database configuration separate from development data before adding tests that access Doctrine.

## 7. Security and Environment Configuration

The current application has no authentication or authorization configured; its routes are publicly accessible to anyone who can reach the local service. Treat it as a private/local development application. Before exposing it to other users or deploying it publicly, assess authentication, authorization, CSRF coverage, validation, and data exposure.

Do not commit real secrets or credentials. Keep local overrides in ignored files such as `app/.env.local` or `app/.env.dev.local`. The committed `app/.env` value for `APP_SECRET` is a placeholder.

Symfony forms provide CSRF protection by default, and the current delete actions check a CSRF token. CSRF protection does not replace authentication or authorization.

## 8. Git Workflow

Run Git commands from the repository root. Review the current branch and working tree before staging changes:

```bash
git branch --show-current
git status
```

Use a feature branch when appropriate, review the staged diff, and commit only the intended files. Do not commit or push unless explicitly requested.

Example commit message styles:

```text
feat: add lesson management
fix: correct exercise answer validation
refactor: improve entity relationships
docs: update installation guide
```

## 9. Current State and Possible Future Work

The repository currently implements CRUD for subjects, courses, lessons, and exercises, plus a dashboard and a browser-side exercise choice interaction. Authentication, learning progress, exercise attempt history, and AI generation are not implemented.

Potential future work includes adding focused application services when business rules grow, expanding functional and persistence tests, and adding style or static-analysis tools. Treat these as proposals; do not describe them as existing project components.
