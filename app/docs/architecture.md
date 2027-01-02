# Manabi – Application Architecture

## 1. Overview

Manabi is a personal learning platform designed to centralize language and music education.

The application provides a structured learning environment where educational content is organized into learning domains, subjects, courses, lessons, and exercises.

The current Gemini workflow generates one lesson at a time, presents an editable session-backed preview, and saves the confirmed lesson into a course. Individual AI exercise generation and personalized learning are future work.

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

The exercise structure stores flexible choices and answers. Existing exercises can be consulted, edited, and corrected; the current AI lesson-generation workflow does not create exercises.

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
├── AI/
│   └── LessonGeneration/
├── Controller/
├── DataFixtures/
├── Entity/
│   └── Traits/
├── Enum/
├── EventSubscriber/
├── Form/
└── Repository/
```

Les enums PHP du projet sont regroupées dans `src/Enum/` sous le namespace `App\Enum`. Elles représentent notamment les niveaux et catégories d’erreur de génération, ainsi que les slugs techniques des matières.

`Lesson` and `Exercise` share timestamp and author metadata through entity traits. A central Doctrine listener fills those fields from the server clock and Symfony's security context; the current in-memory user's identifier is stored as a nullable string, not as a Doctrine association.

Le suivi des appels Gemini repose sur l’entité `GeminiDailyUsage`, son repository et le service dédié `GeminiUsageTracker`. Le générateur commun réserve un appel via une opération SQL atomique, tandis que le tableau de bord lit le compteur du jour.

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

There is no general `Service/` layer in the current source tree. Lesson-generation logic is grouped under `src/AI/LessonGeneration/`; `GeminiContentGenerator` performs shared server-side HTTP communication. `CourseFactory` creates a course with the next subject position and a normalized slug, or reuses a course with the same normalized name. The authenticated lesson-generation controller stores validated lesson data and the course selection (or proposed course name) in the session while the administrator edits the preview. On confirmation, `GeneratedLessonFactory` creates one `Lesson`; a proposed course and its lesson are persisted together only at that point. Courses can also be created, edited, and deleted through the simple course administration pages; courses containing lessons cannot be deleted. Individual exercise generation is not implemented.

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

The current AI increment integrates Google Gemini `generateContent` for generating one lesson at a time. `LessonGenerationParameters`, `LessonGenerationContract`, `GeneratedLessonJsonValidator`, `GeneratedLessonFactory`, and `LessonGenerationService` live under `src/AI/LessonGeneration/`; `GeminiContentGenerator` is shared under `src/AI/`. Gemini is asked to return `application/json`; the application does not send a JSON Schema to the provider. The local validator remains the authoritative contract check.

The authenticated `/admin/lesson-generation` form lets the administrator select a subject and an existing course, or enter a new course name, along with theme and level. The course choices are filtered by subject in the browser and revalidated on the server. After local JSON validation, the controller stores plain generated data and the course selection in the session and redirects to an editable preview. Submitted edits are validated locally before the session draft is replaced. On confirmation, a new course (if requested) and the lesson are persisted together, then the browser is redirected to its subject-scoped URL. No entity is serialized into the session. No real API call has yet been verified with a valid user key.

Provider-specific HTTP concerns remain outside entities, and all provider output and user edits are validated locally. No new Doctrine entity was needed for this lesson-generation flow.

Gemini's API URL, timeouts, response byte limits, and output-token limit are configured through environment variables with committed non-secret defaults in `app/.env`. Symfony injects these values into `GeminiContentGenerator`; `GEMINI_API_KEY` is supplied only by local or deployment secret configuration.

The shared generator reserves a daily call in `gemini_daily_usage` immediately before its HTTP request. A single conditional database upsert enforces the configured limit atomically, including concurrent requests. Daily records use the `Europe/Paris` calendar date and remain available for future usage history. The home dashboard displays only the current day's persisted count, limit, and remaining calls.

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
