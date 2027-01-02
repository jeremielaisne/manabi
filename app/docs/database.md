# Manabi – Database Documentation

## 1. Overview

Manabi uses Doctrine ORM to map its application data to SQLite in the reference Docker Compose configuration.

The current entity hierarchy is:

```text
LearningDomain
    └── Subject
          └── Course
                └── Lesson
                      └── Exercise
```

The field names in the entity tables below are PHP property names. Database column names use Doctrine's configured underscore naming strategy. Nullability describes the Doctrine mapping and database column, not whether a PHP property can temporarily be `null` while an entity is being constructed.

## 2. Database Entities

### 2.1 LearningDomain

Represents a major learning category, such as Languages, Music, or Games.

| Entity property | Doctrine type | Database nullable | Database default / generation | Description |
|---|---|---|---|---|
| `id` | Integer, generated | No | Generated identifier | Primary key |
| `name` | String(100) | No | None | Domain name |
| `slug` | String(120) | No | None | URL-friendly identifier |
| `description` | Text | Yes | None | Domain description |

**Relationships**

- One `LearningDomain` has zero or more `Subject` entities.
- Each `Subject` has exactly one `LearningDomain` in the database.

### 2.2 Subject

Represents a specific learning discipline, such as English, Japanese, Chess, Solfège, or Music Theory.

| Entity property | Doctrine type | Database nullable | Database default / generation | Description |
|---|---|---|---|---|
| `id` | Integer, generated | No | Generated identifier | Primary key |
| `name` | String(100) | No | None | Subject name |
| `slug` | String(120) | No | None | URL-friendly identifier |
| `description` | Text | Yes | None | Subject description |
| `icon` | String(50) | Yes | None | Subject icon |
| `isActive` | Boolean | No | None | Indicates whether the subject is active |
| `createdAt` | Immutable date and time | No | None | Creation date |
| `learningDomain` | ManyToOne association | No | None | Required parent learning domain |

**Relationships**

- Each `Subject` has exactly one `LearningDomain` in the database.
- One `Subject` has zero or more `Course` entities.

### 2.3 Course

Represents a learning program associated with a subject.

| Entity property | Doctrine type | Database nullable | Database default / generation | Description |
|---|---|---|---|---|
| `id` | Integer, generated | No | Generated identifier | Primary key |
| `title` | String(150) | No | None | Course title |
| `slug` | String(180) | No | None | URL-friendly identifier |
| `description` | Text | Yes | None | Course description |
| `position` | Integer | No | None | Display position |
| `subject` | ManyToOne association | No | None | Required parent subject |

**Relationships**

- Each `Course` has exactly one `Subject` in the database.
- One `Course` has zero or more `Lesson` entities.

### 2.4 Lesson

Represents an individual learning unit within a course.

| Entity property | Doctrine type | Database nullable | Database default / generation | Description |
|---|---|---|---|---|
| `id` | Integer, generated | No | Generated identifier | Primary key |
| `course` | ManyToOne association | No | None | Required parent course |
| `title` | String(150) | No | None | Lesson title |
| `slug` | String(180) | No | None | URL-friendly identifier |
| `content` | Text | Yes | None | Main educational content |
| `position` | Integer | No | None | Display position |
| `introduction` | Text | Yes | None | Lesson introduction |
| `examples` | Text | Yes | None | Examples and illustrations |
| `summary` | Text | Yes | None | Lesson summary |
| `createdAt` | DateTimeImmutable | Yes | None | Server-side creation time |
| `updatedAt` | DateTimeImmutable | Yes | None | Server-side last modification time |
| `createdBy` | String(255) | Yes | None | In-memory administrator identifier |
| `updatedBy` | String(255) | Yes | None | In-memory administrator identifier for the last modification |

**Relationships**

- Each `Lesson` has exactly one `Course` in the database.
- One `Lesson` has zero or more `Exercise` entities.

### 2.5 Exercise

Represents an interactive learning activity associated with a lesson.

| Entity property | Doctrine type | Database nullable | Database default / generation | Description |
|---|---|---|---|---|
| `id` | Integer, generated | No | Generated identifier | Primary key |
| `title` | String(150) | No | None | Exercise title |
| `type` | String(50) | No | None | Exercise format |
| `instruction` | Text | Yes | None | Instructions for the learner |
| `question` | Text | Yes | None | Exercise question |
| `choices` | JSON | No | None | Available answer choices |
| `correctAnswer` | JSON | No | None | Expected correct answer data |
| `explanation` | Text | Yes | None | Explanation of the answer |
| `position` | Integer | No | None | Display position |
| `lesson` | ManyToOne association | No | None | Required parent lesson |
| `createdAt` | DateTimeImmutable | Yes | None | Server-side creation time |
| `updatedAt` | DateTimeImmutable | Yes | None | Server-side last modification time |
| `createdBy` | String(255) | Yes | None | In-memory administrator identifier |
| `updatedBy` | String(255) | Yes | None | In-memory administrator identifier for the last modification |

**Relationships**

- Each `Exercise` has exactly one `Lesson` in the database.

### PHP initialization and database defaults

The `Database default / generation` column above describes defaults declared by the Doctrine mappings. No SQL defaults are declared for the mapped fields. Primary keys use generated identifier mapping.

Some PHP properties have initial values before persistence. `Subject` initializes `createdAt` to the current time in its constructor. `Exercise` initializes `choices` and `correctAnswer` to empty PHP arrays. The one-to-many collections are initialized as empty collections. These are PHP-side initial values, not SQL column defaults. Other nullable PHP properties may start as `null` even when their database columns or associations are non-nullable; they must be assigned before persistence.

No unique constraint is declared for the `slug` fields, and no position uniqueness constraint is declared in the entity mappings.

### JSON fields

`choices` and `correctAnswer` are mapped as JSON and represented as PHP arrays by the entity. The entity mappings do not impose a nested JSON schema. The current form transformer accepts JSON arrays and objects (objects become associative PHP arrays), rejects invalid JSON and top-level strings, numbers, or booleans, and maps an empty textarea to an empty array. The interactive choice view currently expects choices and correct answers to be string values.

## 3. Entity Relationship Diagram

The diagram uses database column names for foreign keys and snake-case columns produced by Doctrine's underscore naming strategy.

```mermaid
erDiagram
    LearningDomain ||--o{ Subject : contains
    Subject ||--o{ Course : contains
    Course ||--o{ Lesson : contains
    Lesson ||--o{ Exercise : contains

    LearningDomain {
        int id PK
        string name
        string slug
        text description
    }

    Subject {
        int id PK
        string name
        string slug
        text description
        string icon
        boolean is_active
        datetime_immutable created_at
        int learning_domain_id FK
    }

    Course {
        int id PK
        string title
        string slug
        text description
        int position
        int subject_id FK
    }

    Lesson {
        int id PK
        int course_id FK
        string title
        string slug
        text content
        int position
        text introduction
        text examples
        text summary
    }

    Exercise {
        int id PK
        string title
        string type
        text instruction "nullable"
        text question "nullable"
        json choices
        json correct_answer
        text explanation "nullable"
        int position
        int lesson_id FK
    }
```

Each parent-to-child relationship is one-to-many: a parent may have zero or more children, and each child has one required parent. The foreign key is stored on the child side, which is the owning `ManyToOne` side of each Doctrine association.

## 4. Relationship Management

Each parent entity has an inverse `OneToMany` collection. Each child entity owns a `ManyToOne` association with a non-nullable join column. For example:

```php
// Course.php
#[ORM\OneToMany(
    targetEntity: Lesson::class,
    mappedBy: 'course',
    cascade: ['persist'],
)]
private Collection $lessons;
```

```php
// Lesson.php
#[ORM\ManyToOne(inversedBy: 'lessons')]
#[ORM\JoinColumn(nullable: false)]
private ?Course $course = null;
```

The parent collection associations use `cascade: ['persist']`. This allows newly added children to be persisted through their parent. Cascade remove and orphan removal are not configured.

Relationship setters synchronize both sides. Assigning a child to a different parent removes it from the previous parent's collection and adds it to the new parent's collection. Assigning the same parent again does not add a duplicate.

The PHP association property may be `null` while a new child is being constructed, but the join column is non-nullable. A child must be assigned a parent before it can be persisted.

## 5. Audit Metadata

`Lesson` and `Exercise` use `TimestampableTrait` and `BlameableTrait`. `AuditMetadataListener` fills their audit fields during Doctrine `prePersist` and `preUpdate` events. Timestamps come from the server clock; author fields contain the Symfony security user's identifier as a string, not a Doctrine user relation.

The four columns are nullable so existing rows are preserved without inventing historical metadata. Their `createdAt` and `createdBy` remain `null` until there is reliable creation data; a later edit updates `updatedAt` and sets `updatedBy` to the authenticated identifier, or `null` when no authenticated user is available. `createdAt` and `createdBy` are never replaced during updates.

## 6. Deletion Strategy

The entity mappings do not configure cascade remove or orphan removal. Deleting a parent therefore does not automatically delete its children. The database foreign keys may reject a parent deletion while child rows still reference it. The application must explicitly decide whether to prevent that deletion or handle the child records first.

## 7. Database Migrations

Doctrine Migrations manages database schema changes. Run these commands from the repository root so Docker Compose uses the root `compose.yaml` configuration:

Generate a migration for review:

```bash
docker compose -f compose.yaml exec php php bin/console make:migration
```

Apply pending migrations:

```bash
docker compose -f compose.yaml exec php php bin/console doctrine:migrations:migrate
```

Validate entity mappings and database synchronization:

```bash
docker compose -f compose.yaml exec php php bin/console doctrine:schema:validate
```

Review generated migration SQL and consider existing data before applying a schema change. Commit migrations together with the corresponding entity changes.

## 8. Fixtures

Doctrine Fixtures provides initial development data for learning domains and subjects.

Run the following command from the repository root only when replacing the database contents is intended:

```bash
docker compose -f compose.yaml exec php php bin/console doctrine:fixtures:load
```

**Warning:** This command normally purges existing database data before loading fixtures. Do not run it against data you want to preserve.

## 9. Gemini Daily Usage

`gemini_daily_usage` stores one row per calendar day, keyed by the `Europe/Paris` date. Its `call_count` is incremented by one atomic conditional upsert, so concurrent requests cannot reserve more calls than the configured `GEMINI_DAILY_LIMIT`. Rows for previous dates are retained for future usage history. Calls are recorded before sending the provider request, including requests that later fail.

The table is created by the Gemini usage migration. Apply it using the migration instructions above; do not reset or seed the database to create it.

## 10. Future Database Improvements

Potential future additions include:

- `UserProgress`: track learning progress.
- `ExerciseAttempt`: store exercise answers and results.
- `Flashcard`: manage vocabulary and revision cards.
- `LearningObjective`: store individual learning goals.
- AI-generated content metadata: track content generation and validation.

These entities are not currently implemented and will be introduced when the corresponding features are developed.
