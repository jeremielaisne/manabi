# 🎓 Manabi

**Manabi** is a personal web application dedicated to learning languages and music.

Its goal is to provide a personalized learning environment where users can follow courses, study lessons, complete interactive exercises, and track their progress.

Manabi's long-term direction is to use artificial intelligence for content generation, pedagogical support, and progressively personalized learning. Local foundations for validating a generated course and building its Doctrine object graph are present; the provider/API and user-facing generation workflow are not implemented yet.

## 🎯 Project Goals

- Bring different learning areas together in one application.
- Organize educational content into courses and lessons.
- Provide multiple types of interactive exercises.
- Track learning progress and results.
- Integrate AI to generate personalized courses and exercises.
- Adapt learning content to the user's level and difficulties.

## 📚 Learning Areas

The application is organized around two main learning areas:

### Languages
- English
- Japanese

### Music
- Music Theory
- Music Fundamentals and Solfège

## 🏗️ Architecture

The application uses a hierarchical structure to organize educational content.

```text
LearningDomain
    └── Subject
          └── Course
                └── Lesson
                      └── Exercise
```

### Doctrine Entities

| Entity | Description |
|---|---|
| `LearningDomain` | Main learning area (Languages, Music). |
| `Subject` | Specific subject (English, Japanese, etc.). |
| `Course` | Learning course or program. |
| `Lesson` | Lesson belonging to a course. |
| `Exercise` | Exercise associated with a lesson. |

Relationships between entities are managed using Doctrine ORM.

## 🛠️ Technology Stack

### Backend
- PHP 8.4
- Symfony 7.4 LTS
- Doctrine ORM
- SQLite

### Frontend
- Twig
- HTML / CSS
- JavaScript
- Stimulus
- Symfony AssetMapper

### Development Environment
- Docker
- Docker Compose
- Composer
- Git

## ✨ Current Features

- Learning domain and subject management.
- Course creation and browsing.
- Lesson creation and browsing.
- Exercise management within lessons.
- Educational content display.
- Interactive exercises with answer selection.
- Automatic answer validation.
- Feedback and explanations.
- Navigation between lessons and courses.

## 🤖 Artificial Intelligence

The first course-generation foundations exist in `app/src/AI/CourseGeneration/`: validated generation parameters, a centralized strict JSON contract, response validation, and an in-memory factory for a course with lessons and single-answer multiple-choice exercises. Automated tests cover these foundations. They do not call a provider or save generated content.

The next steps are to build the authenticated administration form and its validation, integrate a provider through a service independent of the interface, connect the form to generation, then build preview/editing and save only after explicit confirmation. This sequence avoids creating a preview with temporary fake data. See [`app/docs/ai-integration.md`](app/docs/ai-integration.md) and [`app/docs/roadmap.md`](app/docs/roadmap.md) for the current boundaries and staged plan.

Longer term, Manabi aims to provide an AI tutor, identify learning difficulties from results, and recommend personalized exercises and revision. These capabilities are not implemented yet.

## 🚀 Installation and Setup

### Requirements

- Docker
- Docker Compose
- Git

### Clone the repository

```bash
git clone <repository-url>
cd manabi
```

### Start the containers

```bash
docker compose up -d
```

### Install dependencies

```bash
docker compose exec php composer install
```

### Run database migrations

```bash
docker compose exec php php bin/console doctrine:migrations:migrate
```

### Access the application

The application is currently available at:

```text
https://manabi-local
```

This address depends on the local Docker and Traefik configuration.

## 🧪 Doctrine Validation

To validate entity mappings and database schema synchronization:

```bash
docker compose exec php php bin/console doctrine:schema:validate
```

## 🗺️ Roadmap

See [`app/docs/roadmap.md`](app/docs/roadmap.md) for completed work, the next generation workflow, provider integration, and longer-term AI goals.

## 📌 Project Philosophy

Manabi is being developed incrementally, with a strong focus on:

- Simplicity of architecture.
- Code maintainability.
- Data model consistency.
- Component reusability.
- Gradual integration of new features.

The goal is to build an evolving, practical, and personalized learning application while following Symfony development best practices.
