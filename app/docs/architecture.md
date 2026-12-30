# Manabi – Application Architecture

## 1. Overview

Manabi is a personal learning platform designed to centralize language and music education.

The application provides a structured learning environment where educational content is organized into learning domains, subjects, courses, lessons, and exercises.

The long-term goal is to integrate Artificial Intelligence (AI) to generate personalized learning programs and educational content based on individual learning objectives.

The application is built with Symfony and follows a simple, maintainable architecture.

## 2. Technology Stack

| Component | Technology |
|---|---|
| Backend | PHP 8.4 |
| Framework | Symfony 7.4 LTS |
| ORM | Doctrine ORM |
| Database | SQLite |
| Templates | Twig |
| Frontend | HTML, CSS, JavaScript |
| JavaScript framework | Stimulus |
| Asset management | Symfony AssetMapper |
| Containerization | Docker and Docker Compose |
| Dependency management | Composer |

## 3. Application Structure

The application is organized around a hierarchical educational content model.

```text
LearningDomain
    └── Subject
          └── Course
                └── Lesson
                      └── Exercise
```

Each level has a specific responsibility.

### LearningDomain

Represents a major learning category.

Examples:
- Languages
- Music

A learning domain groups several subjects.

### Subject

Represents a specific discipline within a learning domain.

Examples:
- English
- Japanese
- Solfège
- Music Theory

A subject belongs to one learning domain and can contain multiple courses.

### Course

Represents a structured learning program associated with a subject.

A course contains multiple lessons and provides an organized learning path.

### Lesson

Represents an individual learning unit within a course.

A lesson can contain:
- An introduction
- Main educational content
- Examples
- A summary
- Multiple exercises

Lessons are ordered using a position field.

### Exercise

Represents an interactive activity associated with a lesson.

An exercise contains:
- A title
- A type
- Instructions
- A question
- Possible choices
- The correct answer
- An explanation
- A position

The exercise structure is designed to support several educational formats in the future.

## 4. Entity Relationships

The application uses Doctrine ORM to manage entity relationships.

| Relationship | Type | Description |
|---|---|---|
| LearningDomain → Subject | One-to-Many | A domain contains multiple subjects. |
| Subject → Course | One-to-Many | A subject contains multiple courses. |
| Course → Lesson | One-to-Many | A course contains multiple lessons. |
| Lesson → Exercise | One-to-Many | A lesson contains multiple exercises. |

Each child entity references its parent through a mandatory Many-to-One relationship.

### Relationship Management

The application follows several principles:

- Parent and child collections must remain synchronized.
- Mandatory relationships cannot be set to `null`.
- Existing children can be reassigned to another parent.
- Deletion is handled explicitly rather than through automatic cascade removal.
- Persistence is managed explicitly through Doctrine's EntityManager.

These rules help maintain data consistency and avoid accidental deletion of educational content.

## 5. Application Layers

The application follows Symfony's standard organization.

```text
src/
├── Controller/
├── Entity/
├── Form/
├── Repository/
└── Service/
```

### Controllers

Controllers handle HTTP requests and coordinate application operations.

Their responsibilities include:
- Retrieving entities.
- Processing forms.
- Validating submitted data.
- Persisting changes.
- Rendering Twig templates.
- Redirecting users after operations.

### Entities

Entities represent the application's domain model.

They define:
- Database fields.
- Doctrine relationships.
- Getters and setters.
- Entity-level relationship management.

### Repositories

Repositories provide database access and entity retrieval operations.

They encapsulate Doctrine queries and allow controllers to retrieve the required data.

### Forms

Symfony Forms handle data input and validation.

They are used to create and edit educational content.

### Services

The service layer will contain reusable business logic as the application grows.

It is also where future AI-related operations will be organized.

## 6. Frontend Architecture

The frontend uses Twig templates rendered by Symfony.

Stimulus provides lightweight JavaScript interactions without requiring a large frontend framework.

Current responsibilities include:
- Displaying educational content.
- Navigating between courses and lessons.
- Selecting exercise answers.
- Checking answers.
- Displaying feedback and explanations.

The frontend is progressively enhanced with JavaScript where interactive behavior is required.

## 7. Artificial Intelligence Integration

AI integration is a planned architectural component.

The objective is to generate complete learning programs from user-defined learning objectives.

### Planned workflow

1. The learner defines a learning objective.
2. The AI generates a structured learning program.
3. The program contains courses and lessons.
4. Exercises are generated according to the educational content.
5. The learner reviews and edits the generated content.
6. The learner validates the program.
7. Approved content is stored in the database.

Generated content will be persisted rather than regenerated every time a page is displayed.

### Planned AI Service Structure

```text
src/
└── Service/
    └── AI/
        ├── AiService.php
        ├── CourseGenerator.php
        ├── ExerciseGenerator.php
        └── PromptBuilder.php
```

This structure is a proposed future organization and has not yet been implemented.

The AI integration should remain independent of the selected provider to make future provider changes easier.

API credentials must be stored securely and must never be committed to the repository.

## 8. Design Principles

The architecture follows these principles:

- **Simplicity:** avoid unnecessary architectural complexity.
- **Maintainability:** keep responsibilities clearly separated.
- **Consistency:** maintain valid entity relationships.
- **Reusability:** favor reusable services and components.
- **Scalability:** allow new learning subjects and exercise types.
- **AI independence:** avoid coupling the application to a single AI provider.

## 9. Future Improvements

Potential architectural improvements include:

- Learning progress tracking.
- Exercise result history.
- Multiple exercise formats.
- Flashcard management.
- Audio support for language learning.
- Personalized learning recommendations.
- AI-generated learning programs.
- Automated content validation.

The architecture will evolve progressively as new features are introduced.