# Manabi – Roadmap

This roadmap separates implemented capabilities from the next user-facing work and longer-term ideas. “Completed” means the behavior exists in the current code; it does not imply that a planned screen or external integration is available.

## Completed

### Application foundations

- [x] Symfony application with the learning hierarchy `LearningDomain → Subject → Course → Lesson → Exercise`.
- [x] Doctrine mappings and synchronized parent/child relationship methods.
- [x] CRUD workflows for subjects, courses, lessons, and exercises.
- [x] Stable ordering for learning domains, subjects, courses, lessons, and exercises.
- [x] Form and entity validation, including the exercise JSON form transformer.
- [x] Form-based authentication and CSRF-protected deletion flows.
- [x] PHPUnit coverage for entities, forms, controllers, repositories, and AI generation foundations.
- [x] PHPStan, PHP-CS-Fixer, Symfony container lint, and Twig lint commands.

### AI course-generation foundations

- [x] Generation parameters and their constraints (`GenerationParameters`).
- [x] Centralized generation limits and supported values (`GenerationContract`).
- [x] Strict JSON response validation (`GeneratedCourseJsonValidator`): JSON size, exact keys, required fields and types, text limits, requested lesson/exercise counts, sequential positions, and single-choice QCM consistency.
- [x] Single-line checks for titles, exercise questions and instructions, and QCM choices.
- [x] In-memory creation of a `Course → Lesson → Exercise` object graph (`GeneratedCourseFactory`), including server-side slugs, ordering after existing courses, and synchronized associations.
- [x] Unit tests for valid and invalid parameters, response validation, and entity graph construction.

These are local foundations only. They do not call an AI provider, expose a generation screen, preview or edit generated content, or save generated courses.

## In progress

No user-facing AI generation feature is currently in progress. The technical foundation is complete; the following section is the next priority to start.

## Next steps: course generation workflow

Implement the workflow in this order so the preview is built around real generated content rather than temporary fake data:

1. [ ] Build the authenticated administration form and validate the selected existing subject, theme, level, lesson count, and exercises per lesson.
2. [ ] Integrate an AI provider through a service independent of the interface. Keep credentials server-side, send the validated parameters, and handle provider failures and malformed output.
3. [ ] Connect the form to that generation service. Validate the response with `GeneratedCourseJsonValidator` and build the in-memory graph with `GeneratedCourseFactory`.
4. [ ] Build the preview and editing flow for the generated course, lessons, and exercises.
5. [ ] Persist the edited graph only after explicit administrator confirmation.

Add focused tests at each step. Apply proportionate limits for response size, timeouts, usage, and cost, with bounded retries only where safe. Do not present locally assembled or fixture data as successful AI generation.

## Long-term direction

Manabi should make AI central to content generation, pedagogical support, and progressively personalized learning. Later increments may include:

- [ ] An AI tutor that explains concepts and supports the learner in context.
- [ ] Learning progress and exercise-result tracking, after defining the concrete product needs.
- [ ] Identifying recurring difficulties from learner results.
- [ ] Recommending targeted exercises and personalized revision.
- [ ] Adapting learning content and difficulty from observed results.

These are future capabilities, not current application behavior. Introduce data structures or entities only when a specific workflow requires them; no additional Doctrine entity is needed for the current generation foundation.
