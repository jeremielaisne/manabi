# Manabi – Roadmap

## 1. Overview

This document tracks the development progress of Manabi and lists planned improvements.

The roadmap is organized into completed features, current priorities, and future developments.

The project is developed incrementally, with a focus on maintaining a simple and consistent architecture.

## 2. Completed Features

### Project Foundation

- [x] Symfony application setup.
- [x] Docker development environment.
- [x] Docker Compose configuration.
- [x] SQLite database integration.
- [x] Doctrine ORM configuration.
- [x] Doctrine Migrations integration.
- [x] Git repository and GitHub integration.
- [x] Makefile for common development commands.
- [x] Initial project documentation.

### Educational Content Structure

- [x] LearningDomain entity.
- [x] Subject entity.
- [x] Course entity.
- [x] Lesson entity.
- [x] Exercise entity.
- [x] Doctrine entity relationships.
- [x] Bidirectional relationship synchronization.
- [x] Mandatory parent-child relationships.

### Application Interface

- [x] Main dashboard.
- [x] Learning domain display.
- [x] Subject navigation.
- [x] Course creation and display.
- [x] Lesson creation and display.
- [x] Exercise creation and display.
- [x] Basic educational content layout.
- [x] Navigation between lessons.

### Interactive Exercises

- [x] Exercise answer choices.
- [x] Answer selection.
- [x] Answer validation.
- [x] Correct and incorrect feedback.
- [x] Answer explanations.
- [x] Stimulus integration.

## 3. Current Priorities

### Exercise System Improvements

- [ ] Define a flexible exercise data structure.
- [ ] Support multiple exercise formats.
- [ ] Improve answer validation.
- [ ] Improve exercise presentation.
- [ ] Add better handling of alternative answers.

### Application Improvements

- [ ] Improve form validation.
- [ ] Add editing and deletion workflows.
- [ ] Improve navigation and user experience.
- [ ] Add consistent ordering for educational content.
- [ ] Improve responsive layouts.

## 4. AI Integration

### Learning Program Generation

- [ ] Define the AI provider abstraction.
- [ ] Implement the AI service layer.
- [ ] Integrate an AI provider.
- [ ] Build the learning objective form.
- [ ] Generate complete learning programs.
- [ ] Generate courses and lessons.
- [ ] Generate associated exercises.
- [ ] Validate structured AI responses.
- [ ] Implement a preview and editing interface.
- [ ] Save approved content using Doctrine.

### AI-Assisted Learning

- [ ] Generate additional exercises.
- [ ] Correct free-text answers.
- [ ] Provide personalized explanations.
- [ ] Adapt difficulty according to results.
- [ ] Recommend activities based on learning progress.

## 5. Learning Progress

- [ ] Design the UserProgress entity.
- [ ] Store exercise attempts and results.
- [ ] Track lesson completion.
- [ ] Track course completion.
- [ ] Display learning statistics.
- [ ] Identify areas requiring improvement.

## 6. Flashcards and Revision

- [ ] Design the Flashcard entity.
- [ ] Create flashcards manually.
- [ ] Generate flashcards using AI.
- [ ] Implement flashcard review interactions.
- [ ] Introduce spaced repetition.
- [ ] Track revision history.

## 7. Language Learning Features

- [ ] Vocabulary management.
- [ ] Audio playback.
- [ ] Pronunciation practice.
- [ ] Listening comprehension.
- [ ] Grammar exercises.
- [ ] Conversation practice.

## 8. Music Learning Features

- [ ] Music theory exercises.
- [ ] Note recognition.
- [ ] Rhythm exercises.
- [ ] Ear training.
- [ ] Audio-based exercises.
- [ ] Interactive music notation.

## 9. Technical Improvements

- [ ] Add automated tests.
- [ ] Improve application error handling.
- [ ] Add structured logging.
- [ ] Improve security configuration.
- [ ] Add database backup procedures.
- [ ] Improve development and deployment workflows.

## 10. Long-Term Vision

The long-term objective is to transform Manabi into a personalized learning environment.

The application should progressively become capable of:

- Generating complete learning programs.
- Adapting educational content to individual needs.
- Evaluating learning performance.
- Identifying weaknesses.
- Recommending personalized exercises.
- Supporting multiple learning disciplines.

Manabi should remain simple to maintain while progressively gaining more advanced educational capabilities.