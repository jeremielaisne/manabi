# 🎓 Manabi

**Manabi** is a personal web application dedicated to learning languages and music.

Its goal is to provide a personalized learning environment where users can follow courses, study lessons, complete interactive exercises, and track their progress.

In the future, the application will integrate artificial intelligence to generate complete learning paths tailored to individual learning goals.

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

## 🤖 Artificial Intelligence — Future Goals

AI integration is one of the main planned improvements for the project.

The goal is to allow learners to define a learning objective and let AI build a personalized learning path.

### Planned Workflow

1. Define a learning objective, level, and time frame.
2. Generate a complete learning program using AI.
3. Create multiple courses and lessons.
4. Generate exercises adapted to the learning content.
5. Preview, review, and approve the generated program.
6. Save approved content to the database.
7. Track results and adapt future exercises.

### Planned Exercise Types

- Multiple-choice questions
- True or False
- Translation
- Fill in the blanks
- Free-text answers
- Reading comprehension
- Word matching

AI-generated content will be stored in the database so it can be accessed and reused without repeatedly calling the API.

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

- [ ] Finalize support for multiple exercise types.
- [ ] Integrate an AI API.
- [ ] Generate complete learning paths.
- [ ] Add a learning progress tracking system.
- [ ] Store exercise results and history.
- [ ] Adapt exercises to individual learning difficulties.
- [ ] Add a flashcard system.
- [ ] Add audio features for language learning.
- [ ] Improve the user interface and overall experience.

## 📌 Project Philosophy

Manabi is being developed incrementally, with a strong focus on:

- Simplicity of architecture.
- Code maintainability.
- Data model consistency.
- Component reusability.
- Gradual integration of new features.

The goal is to build an evolving, practical, and personalized learning application while following Symfony development best practices.