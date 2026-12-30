# Manabi – Database Documentation

## 1. Overview

Manabi uses Doctrine ORM to manage its application data.

The database is currently powered by SQLite.

The data model is designed around a hierarchical educational structure:

```text
LearningDomain
    └── Subject
          └── Course
                └── Lesson
                      └── Exercise
```

Each entity represents a specific level of the learning structure.

## 2. Database Entities

### 2.1 LearningDomain

Represents a major learning category.

Examples:
- Languages
- Music

| Field | Type | Nullable | Description |
|---|---|---|---|
| id | Integer | No | Primary key |
| name | String(100) | No | Domain name |
| slug | String(120) | No | URL-friendly identifier |
| description | Text | Yes | Domain description |

**Relationships**

- One LearningDomain has many Subjects.
- A Subject belongs to one LearningDomain.

### 2.2 Subject

Represents a specific learning discipline.

Examples:
- English
- Japanese
- Solfège
- Music Theory

| Field | Type | Nullable | Description |
|---|---|---|---|
| id | Integer | No | Primary key |
| name | String(100) | No | Subject name |
| slug | String(120) | No | URL-friendly identifier |
| description | Text | Yes | Subject description |
| icon | String | Yes | Subject icon |
| isActive | Boolean | No | Indicates whether the subject is active |
| createdAt | DateTimeImmutable | No | Creation date |
| learningDomain | ManyToOne | No | Parent learning domain |

**Relationships**

- Many Subjects belong to one LearningDomain.
- One Subject has many Courses.

### 2.3 Course

Represents a learning program associated with a Subject.

| Field | Type | Nullable | Description |
|---|---|---|---|
| id | Integer | No | Primary key |
| title | String(150) | No | Course title |
| slug | String(180) | No | URL-friendly identifier |
| description | Text | Yes | Course description |
| position | Integer | No | Display order |
| subject | ManyToOne | No | Parent subject |

**Relationships**

- Many Courses belong to one Subject.
- One Course has many Lessons.

### 2.4 Lesson

Represents an individual learning unit within a Course.

| Field | Type | Nullable | Description |
|---|---|---|---|
| id | Integer | No | Primary key |
| title | String(150) | No | Lesson title |
| slug | String(180) | No | URL-friendly identifier |
| introduction | Text | Yes | Lesson introduction |
| content | Text | Yes | Main educational content |
| examples | Text | Yes | Examples and illustrations |
| summary | Text | Yes | Lesson summary |
| position | Integer | No | Display order |
| course | ManyToOne | No | Parent course |

**Relationships**

- Many Lessons belong to one Course.
- One Lesson has many Exercises.

### 2.5 Exercise

Represents an interactive learning activity associated with a Lesson.

| Field | Type | Nullable | Description |
|---|---|---|---|
| id | Integer | No | Primary key |
| title | String(150) | No | Exercise title |
| type | String(50) | No | Exercise format |
| instruction | Text | No | Instructions for the learner |
| question | Text | No | Exercise question |
| choices | JSON | No | Available answer choices |
| correctAnswer | JSON | No | Expected correct answer |
| explanation | Text | No | Explanation of the answer |
| position | Integer | No | Display order |
| lesson | ManyToOne | No | Parent lesson |

**Relationships**

- Many Exercises belong to one Lesson.

### JSON Fields

The `choices` and `correctAnswer` fields use JSON to support flexible exercise structures.

Example:

```json
{
    "choices": [
        "Hello",
        "Goodbye",
        "Thank you"
    ],
    "correctAnswer": [
        "Hello"
    ]
}
```

The JSON structure may evolve to support different exercise formats, including:

- Multiple-choice questions.
- True or False.
- Translation.
- Fill in the blanks.
- Free-text answers.
- Word matching.

The current implementation uses an array of choices and an array of correct answers for the interactive selection exercise.

## 3. Entity Relationship Diagram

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
        boolean isActive
        datetime createdAt
        int learningDomain_id FK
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
        string title
        string slug
        text introduction
        text content
        text examples
        text summary
        int position
        int course_id FK
    }

    Exercise {
        int id PK
        string title
        string type
        text instruction
        text question
        json choices
        json correctAnswer
        text explanation
        int position
        int lesson_id FK
    }
```

## 4. Relationship Management

Doctrine relationships are managed using bidirectional associations.

The parent entity contains a `OneToMany` collection, while the child entity contains the owning `ManyToOne` relationship.

For example:

```php
// Course.php

#[ORM\OneToMany(
    mappedBy: 'course',
    targetEntity: Lesson::class
)]
private Collection $lessons;
```

```php
// Lesson.php

#[ORM\ManyToOne(inversedBy: 'lessons')]
#[ORM\JoinColumn(nullable: false)]
private ?Course $course = null;
```

### Synchronization

The relationship setters are responsible for keeping both sides synchronized.

For example, assigning a Lesson to another Course updates:
- The Lesson's `course` property.
- The previous Course's lessons collection.
- The new Course's lessons collection.

This avoids inconsistent in-memory entity relationships.

### Mandatory Relationships

The following relationships are mandatory:

- Subject → LearningDomain
- Course → Subject
- Lesson → Course
- Exercise → Lesson

A child entity must always belong to a parent entity.

Reassignment is allowed, but detaching a child without assigning a new parent is not.

## 5. Deletion Strategy

Automatic cascade removal and orphan removal are not enabled for these relationships.

This is intentional.

Deleting a parent must not automatically delete all its educational content without an explicit decision.

Deletion operations should be handled explicitly through controllers or dedicated services.

Before deleting a parent, the application must consider its associated children.

## 6. Database Migrations

Doctrine Migrations manages database schema changes.

When an entity or its mapping changes, generate a migration:

```bash
docker compose exec php php bin/console make:migration
```

Apply pending migrations:

```bash
docker compose exec php php bin/console doctrine:migrations:migrate
```

Validate entity mappings and database synchronization:

```bash
docker compose exec php php bin/console doctrine:schema:validate
```

Migrations should be committed to Git together with the corresponding entity changes.

## 7. Fixtures

Doctrine Fixtures provides initial development data.

Fixtures are used to populate the database with example learning domains and subjects.

Load fixtures with:

```bash
docker compose exec php php bin/console doctrine:fixtures:load
```

**Warning:** This command normally purges existing database data before loading fixtures. Do not run it against data you want to preserve.

## 8. Future Database Improvements

Potential future additions include:

- UserProgress: track learning progress.
- ExerciseAttempt: store exercise answers and results.
- Flashcard: manage vocabulary and revision cards.
- LearningObjective: store individual learning goals.
- AI-generated content metadata: track content generation and validation.

These entities are not currently implemented and will be introduced when the corresponding features are developed.