# Manabi – Application Architecture

## 1. Overview

Manabi is a personal learning platform designed to centralize language and music education.

The application provides a structured learning environment where educational content is organized into learning domains, subjects, courses, lessons, and exercises.

The long-term goal is to make Artificial Intelligence (AI) central to content generation, pedagogical support, and progressively personalized learning. Local course-generation foundations and a first Google Gemini API integration are implemented, including a session-backed editable preview; persistence of generated content remains future work.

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
The subject lesson page lists lessons from all of its courses and uses each course title as a visual group heading. These headings are presentation-only; lessons have no separate category field or entity.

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

The exercise structure stores flexible choices and answers, while the current generated-course contract supports only single-answer multiple-choice exercises (`multiple_choice`). Other exercise formats are not part of the current AI generation flow.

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
├── AI/CourseGeneration/
├── Controller/
├── DataFixtures/
├── Entity/
├── Form/
└── Repository/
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

### Application logic

There is no general `Service/` layer in the current source tree. AI course-generation logic is grouped under `src/AI/CourseGeneration/`: `GenerationParameters` describes request parameters, `GenerationContract` centralizes provider-neutral contract limits and static data types, and `GeminiContentGenerator` performs server-side HTTP communication. `CourseGenerationService` builds the prompt and validates provider output with `GeneratedCourseJsonValidator`, which returns normalized data. After successful validation, the authenticated controller stores the normalized data and generation parameters in the session, then calls `GeneratedCourseFactory` on each preview request to build a `Course → Lesson → Exercise` object graph in memory. The edit form revalidates the submitted content before updating the session draft. The entities are never stored in the session or persisted to the database.

## 6. Frontend Architecture

The frontend uses Twig templates rendered by Symfony.

Stimulus provides lightweight JavaScript interactions without requiring a large frontend framework.

Current responsibilities include:
- Displaying educational content.
- Navigating directly from a subject to its lessons and opening exercises.
- Selecting exercise answers.
- Checking answers.
- Displaying feedback and explanations.

The frontend is progressively enhanced with JavaScript where interactive behavior is required.

## 7. Artificial Intelligence Integration

The first AI increment has local foundations and a Google Gemini `generateContent` integration for generating content for an existing subject. `GenerationParameters`, `GenerationContract`, `GeneratedCourseJsonValidator`, `GeneratedCourseFactory`, `GeminiContentGenerator`, and `CourseGenerationService` are implemented under `src/AI/CourseGeneration/`, with corresponding PHPUnit tests under `tests/AI/CourseGeneration/`. Gemini is asked to return `application/json`; the application does not send a JSON Schema to the provider. The local validator remains the authoritative contract check.

The authenticated `/admin/course-generation` form calls the service after parameter validation. `CourseGenerationService` depends directly on `GeminiContentGenerator`, which uses the configured model and server-side API key. After local JSON validation, the controller stores plain generated data in the session and redirects to an editable preview. The preview route reconstructs the entities in memory; submitted edits are validated locally before the session draft is replaced. No entity is persisted or stored in the session. No real API call has yet been verified with a valid user key.

The remaining flow is persisting the edited preview only after explicit administrator approval. Provider-specific HTTP concerns remain outside entities, and all provider output and user edits are validated locally. No new Doctrine entity is needed for this first course-generation flow.

The longer-term direction includes an AI tutor, learning-result analysis, identification of difficulties, and personalized revision. Those capabilities are not implemented and should be introduced incrementally when their workflows are defined.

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
- AI-generated learning programs beyond the current in-memory foundation.
- Learner progress and result history, if required by a defined workflow.

The architecture will evolve progressively as new features are introduced.
