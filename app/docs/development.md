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
    │   ├── AI/
    │   ├── Controller/
    │   ├── DataFixtures/
    │   ├── Entity/
    │   ├── Enum/
    │   ├── EventSubscriber/
    │   ├── Form/
    │   └── Repository/
    ├── templates/
    ├── tests/
    │   ├── AI/
    │   ├── Controller/
    │   ├── Entity/
    │   ├── Form/
    │   └── Repository/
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

The Makefile resolves and selects the root `compose.yaml` itself, so its targets can be invoked from the repository root regardless of the shell's working directory.

Install dependencies directly in the PHP container:

```bash
docker compose -f compose.yaml exec php composer install
```

The Makefile's `composer` target forwards `COMPOSER_ARGS` to Composer. Its `install` target builds the image, starts the services, and runs `composer install`:

```bash
make -f app/Makefile install
```

## 4. Current Application Organization

The current domain hierarchy is `LearningDomain → Subject → Course → Lesson → Exercise`.

- **Controllers** in `app/src/Controller/` handle requests, process forms, use repositories and Doctrine's entity manager, and render Twig templates.
- **Entities** in `app/src/Entity/` define Doctrine attributes, properties, and relationship methods.
- **Entity traits** in `app/src/Entity/Traits/` share the server-managed timestamps and author identifiers of lessons and exercises; `AuditMetadataListener` applies them centrally on Doctrine lifecycle events.
- **Form Types** in `app/src/Form/` define the current entity forms. `ExerciseType` uses model transformers to convert JSON textareas to PHP arrays.
- **Repositories** in `app/src/Repository/` extend Doctrine's `ServiceEntityRepository`. They provide ordered queries for learning content; `CourseRepository` provides the subject's courses so lesson generation can reuse or select the correct parent.
- **Twig templates** in `app/templates/` render pages and reusable form fragments. `base.html.twig` provides the shared layout.
- **Stimulus controllers** in `app/assets/controllers/` implement the current browser interactions, including exercise answer checks and filtering generation-form course choices by subject.
- **Enums** represent closed values such as generation levels, error categories, supported interface locales, and the English URL-to-database subject slug mapping.
- **Gemini usage tracking** stores one daily record per `Europe/Paris` date in `GeminiDailyUsage`; `GeminiDailyUsageRepository` uses a conditional atomic upsert and `GeminiUsageTracker` applies the shared daily limit.
- **Audit authors** are the authenticated Symfony user's `getUserIdentifier()` string. The current security provider is in memory, so audit columns intentionally have no Doctrine `User` relation.
- **Locale session subscriber** restores the supported `fr` or `en` locale from the session without adding locale prefixes to technical URLs.
- **Assets** are managed by Symfony AssetMapper from `app/assets/`.
- **Fixtures** in `app/src/DataFixtures/` provide initial learning domains and subjects. Loading fixtures may purge existing data.
- **Tests** are in `app/tests/`; PHPUnit is configured by `app/phpunit.dist.xml`.

There is no general `Service/` directory. `app/src/AI/LessonGeneration/` contains lesson parameters, the JSON contract and validator, the Gemini-backed generation service, and the lesson factory. `app/src/Factory/CourseFactory.php` creates or reuses courses with normalized slugs and the next subject position. The shared `app/src/AI/GeminiContentGenerator.php` handles server-side HTTP. The authenticated lesson-generation controller stores validated lesson data and the selected course or proposed course name in the session, renders an editable preview, revalidates edits, and persists the lesson only after confirmation. A proposed course is persisted together with its lesson at confirmation; generation failures and abandoned previews do not create courses.

## 5. Coding Conventions

### PHP and Symfony

Current code uses typed method parameters and return types in entities and controller actions, Symfony route attributes, dependency injection for repositories and the entity manager, and Doctrine attribute mappings. PHPStan and PHP-CS-Fixer are configured and exposed through the Makefile.

Use focused methods, clear names, and explicit types. The configured PHP-CS-Fixer ruleset is `@Symfony`; PHPStan is configured at level 5.

Keep controller actions focused on request coordination. Use Form Types for request fields and repositories for database queries. Add a service only when a reusable or substantial application rule needs a clear home; do not create a service layer solely to match a directory diagram.

### Forms and Validation

Symfony Form Types currently define fields and handle form transformation. The application controllers call `handleRequest()` and check `isSubmitted()` and `isValid()` before persistence.

Symfony validation constraints are present on relevant entities and on `LessonGenerationParameters`; form and entity validation behavior has PHPUnit coverage. The lesson JSON validator applies its own strict contract checks before data reaches the factory. Continue deriving constraints from domain rules and cover server-side behavior with tests. Do not assume a field's HTML `required` attribute replaces server-side validation.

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

The PHPUnit suite covers entity relationship synchronization, form contracts and validation, authentication and controller data consistency, repository ordering, and the one-lesson Gemini generation workflow. Test files are grouped under `app/tests/Entity/`, `Form/`, `Controller/`, `Repository/`, and `AI/LessonGeneration/`.

Run the full suite from the repository root:

```bash
docker compose -f compose.yaml exec php php bin/phpunit
```

Run the existing relationship test by itself:

```bash
docker compose -f compose.yaml exec php php bin/phpunit tests/Entity/EntityRelationshipTest.php
```

The Makefile exposes the relevant checks from the repository root:

```bash
make -f app/Makefile lint
make -f app/Makefile quality
make -f app/Makefile test
```

The current GitHub Actions workflow at `.github/workflows/ci.yml` is the authoritative CI configuration. Check that file for the exact automated steps; do not infer a successful run from a local check or claim a workflow passed without checking its run.

When adding behavior, add focused tests for the behavior and run the relevant test first, then the full suite when practical. Keep test database configuration separate from development data before adding tests that access Doctrine.

## 7. Security and Environment Configuration

The application has form-based authentication configured. Review `config/packages/security.yaml` and the security controller when changing access rules. The application is still oriented toward a single local administrator; reassess authorization and deployment hardening before exposing it as a multi-user public service.

Do not commit real secrets or credentials. Keep local overrides in ignored files such as `app/.env.local` or `app/.env.dev.local`. The committed `app/.env` value for `APP_SECRET` is a placeholder.

Gemini configuration uses `GEMINI_API_KEY` and `GEMINI_MODEL`. The tracked `app/.env` provides empty placeholders for these two values and non-secret defaults for the API URL, timeouts, response byte limits, output-token limit, and daily call limit (`GEMINI_API_BASE_URL`, `GEMINI_TIMEOUT`, `GEMINI_MAX_DURATION`, `GEMINI_MAX_RESPONSE_BYTES`, `GEMINI_MAX_ERROR_RESPONSE_BYTES`, `GEMINI_MAX_OUTPUT_TOKENS`, `GEMINI_DAILY_LIMIT`). These values can be overridden through the process environment or ignored `app/.env.local`.

The daily limit defaults to 20 calls. The counter is persisted rather than stored in the session, reserves calls immediately before the Gemini HTTP request, counts failed requests, and automatically uses the `Europe/Paris` calendar date. Apply the new migration from the repository root after reviewing it:

```bash
docker compose -f compose.yaml exec php php bin/console doctrine:migrations:migrate --no-interaction
```

Do not run this command against a production database without the usual backup and migration review.

Create a key in Google AI Studio and copy the exact ID of the chosen available model into ignored `app/.env.local`:

```dotenv
GEMINI_API_KEY=replace_with_your_local_key
GEMINI_MODEL=replace_with_the_exact_model_id_from_ai_studio
```

Never put a real key in `app/.env`, source code, Twig, JavaScript, or logs. Requests are made by Symfony HttpClient from the PHP container; no browser code receives the key. Tests use a mock HTTP client and do not require a key.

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

The repository implements subject management, course creation, consultation and editing of courses, lessons, and exercises, form-based authentication, and browser-side exercise and course-selection interactions. Manual lesson and exercise creation is not available; a generated lesson and any new parent course are saved only after administrator confirmation. The authenticated lesson-generation form calls Google Gemini and displays a session-backed editable preview. The real provider call has not been verified with a valid key and model. Individual AI exercise generation, learning progress, and exercise attempt history remain future work.

Later AI work includes operational validation with the configured provider, individual exercise generation, cost and usage monitoring, AI tutoring, and personalized revision. Add focused services or persistence structures only when a defined workflow requires them.
