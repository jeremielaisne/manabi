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

The contract and factory foundations listed above do not call a provider. The administration and provider integration status is tracked separately below; preview, editing, and saving generated courses are still absent.

### Gemini generation request

- [x] Authenticated administration form and server-side validation for generation parameters.
- [x] Google Gemini `generateContent` adapter using Symfony HttpClient, configurable model and server-side API key.
- [x] Generation service that builds pedagogical instructions, sends requested parameters, and validates the returned JSON with the existing contract validator.
- [x] Safe handling for missing configuration, transport and HTTP errors, malformed/incomplete responses, and oversized output, without automatic retries.
- [x] Mocked HTTP tests for request construction, provider errors, response parsing, contract rejection, and no course persistence.

The implementation has not yet been verified against Google Gemini with a real, valid API key and a model available to the configured AI Studio project. Automated tests do not make real provider calls.

## In progress

- [ ] Configure a real local Gemini key and exact model ID, then verify an end-to-end generation request with the selected AI Studio project/model. No key is committed, and the automated suite uses mocked HTTP responses.

## Next steps: course preview and confirmation

1. [ ] Preview the validated generated course, lessons, and exercises using the in-memory result returned by the generation service.
2. [ ] Let the administrator edit the generated content before approval.
3. [ ] Persist the edited graph only after explicit administrator confirmation.

No generated course, lesson, or exercise is currently saved by the generation flow. Add focused tests for the preview handoff and confirmed persistence when those steps are implemented. Do not add automatic retries without a bounded policy because each repeat may incur provider cost.

## Long-term direction

Manabi should make AI central to content generation, pedagogical support, and progressively personalized learning. Later increments may include:

- [ ] An AI tutor that explains concepts and supports the learner in context.
- [ ] Learning progress and exercise-result tracking, after defining the concrete product needs.
- [ ] Identifying recurring difficulties from learner results.
- [ ] Recommending targeted exercises and personalized revision.
- [ ] Adapting learning content and difficulty from observed results.

These are future capabilities, not current application behavior. Introduce data structures or entities only when a specific workflow requires them; no additional Doctrine entity is needed for the current generation foundation.
