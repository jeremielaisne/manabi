# Manabi – Development Guide

## 1. Introduction

This document describes the development workflow and coding conventions used in Manabi.

The goal is to maintain a clean, consistent, and maintainable codebase while allowing the application to evolve progressively.

## 2. Project Structure

The main application structure follows Symfony conventions.

```text
manabi/
├── assets/
│   ├── controllers/
│   └── styles/
├── config/
├── migrations/
├── public/
├── src/
│   ├── Controller/
│   ├── Entity/
│   ├── Form/
│   ├── Repository/
│   └── Service/
├── templates/
│   ├── course/
│   ├── dashboard/
│   ├── exercise/
│   ├── lesson/
│   └── subject/
├── tests/
├── docs/
├── docker-compose.yml
├── Makefile
├── composer.json
└── README.md
```

The structure may evolve as new features are introduced.

## 3. Development Environment

The application runs inside Docker containers.

Use the Makefile to simplify common operations.

Start the environment:

```bash
make up
```

Open a terminal inside the PHP container:

```bash
make terminal
```

Run Symfony commands:

```bash
make console
```

Install dependencies:

```bash
make composer
```

## 4. Coding Conventions

### PHP

- Follow PSR-12 coding standards.
- Use strict and meaningful naming conventions.
- Prefer typed method arguments and return values.
- Keep methods focused on a single responsibility.
- Avoid unnecessary duplication.
- Use dependency injection instead of manually instantiating services.

Example:

```php
public function findActiveSubjects(): array
{
    return $this->createQueryBuilder('s')
        ->andWhere('s.isActive = :active')
        ->setParameter('active', true)
        ->orderBy('s.name', 'ASC')
        ->getQuery()
        ->getResult();
}
```

### Symfony

Follow Symfony conventions:

- Controllers handle HTTP requests and responses.
- Forms manage user input and validation.
- Repositories handle database queries.
- Services contain reusable business logic.
- Twig templates handle HTML rendering.

Avoid putting complex business logic directly inside controllers.

### Twig

- Keep templates focused on presentation.
- Reuse the base layout.
- Use Twig's escaping mechanisms.
- Avoid duplicating common interface elements.
- Keep complex application logic in PHP rather than Twig.

### JavaScript

Manabi uses Stimulus for frontend interactions.

- Create a dedicated controller for each meaningful interactive component.
- Keep JavaScript focused on user interactions.
- Avoid duplicating business rules already handled by the backend.
- Use Symfony AssetMapper to manage frontend assets.

## 5. Doctrine and Entity Management

### Entity Relationships

The educational content follows this structure:

```text
LearningDomain
    └── Subject
          └── Course
                └── Lesson
                      └── Exercise
```

Each child entity must belong to its parent.

### Relationship Rules

- Parent collections must remain synchronized with child associations.
- Mandatory relationships must not be set to `null`.
- Children can be reassigned to another parent.
- Automatic cascade removal should not be introduced without an explicit business requirement.
- Entity persistence must be handled through Doctrine's EntityManager.

### Database Changes

Whenever an entity mapping changes, generate a migration:

```bash
make migration
```

Review the generated migration before applying it.

Apply migrations:

```bash
make migrate
```

Validate the schema:

```bash
docker compose exec php php bin/console doctrine:schema:validate
```

Always commit migrations together with the corresponding entity changes.

## 6. Forms and Controllers

### Forms

Symfony Form Types should define the fields and validation rules associated with each entity.

Example:

```php
$builder
    ->add('title')
    ->add('description');
```

When an entity belongs to a parent, the parent can be retrieved from the request and assigned in the controller.

This avoids unnecessarily exposing relationship fields in forms when the parent is already known from the navigation context.

### Controllers

Controllers should:

1. Retrieve the required entities.
2. Create and process forms.
3. Validate submitted data.
4. Persist valid changes.
5. Redirect or render the appropriate template.

For reusable or complex operations, move the business logic into a service.

## 7. Git Workflow

Git is used to track application changes.

The main branch is:

```text
main
```

### Recommended Workflow

Check the current branch:

```bash
git branch --show-current
```

Check the working tree:

```bash
git status
```

Create a feature branch for a new development task:

```bash
git checkout -b feature/feature-name
```

Stage changes:

```bash
git add .
```

Commit changes:

```bash
git commit -m "Add feature description"
```

Push the branch:

```bash
git push -u origin feature/feature-name
```

Merge completed and reviewed changes into `main` when appropriate.

### Commit Message Examples

```text
feat: add lesson management
fix: correct exercise answer validation
refactor: improve entity relationships
docs: update installation guide
```

## 8. Security

Security must be considered throughout development.

- Never commit passwords, API keys, or private credentials.
- Keep local environment variables in `.env.local`.
- Ensure `.env.local` is excluded from Git.
- Do not expose sensitive information in application logs.
- Validate and sanitize user input.
- Use Symfony's security components when authentication is introduced.

## 9. Development Checklist

Before committing a feature, check the following:

- [ ] The feature works locally.
- [ ] PHP syntax is valid.
- [ ] Entity relationships remain consistent.
- [ ] Database migrations are included when necessary.
- [ ] Twig templates render correctly.
- [ ] No sensitive information is committed.
- [ ] Git changes have been reviewed.

Useful checks:

```bash
make lint
docker compose exec php php bin/console doctrine:schema:validate
git status
```

## 10. Development Philosophy

Manabi is developed incrementally.

The project prioritizes:

- Simple architecture.
- Clear separation of responsibilities.
- Consistent data management.
- Reusable components.
- Maintainable code.
- Progressive feature development.

New architectural complexity should only be introduced when justified by actual application requirements.