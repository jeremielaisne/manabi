# Manabi – Roadmap

This roadmap separates implemented capabilities from work that remains. “Completed” describes current code behavior; it does not imply that a live Gemini provider call has been verified.

## Implemented

### Application foundations

- [x] Symfony application with the learning hierarchy `LearningDomain → Subject → Course → Lesson → Exercise`.
- [x] Doctrine mappings and synchronized parent/child relationship methods.
- [x] Consultation, editing, and deletion workflows for existing courses, lessons, and exercises.
- [x] Direct subject pages at `/courses/{slug}`, listing lessons across all courses for that subject.
- [x] Subject-scoped lesson and exercise URLs, with 404 responses for mismatched subject slugs.
- [x] Form-based authentication, `ROLE_ADMIN` protection, and CSRF-protected deletion and exercise-check flows.
- [x] Stimulus exercise answer checking through the existing AJAX endpoint.
- [x] French and English interface translations in the Symfony message catalogue, with a session-backed language switch.
- [x] English subject URL slugs mapped to existing database slugs without changing the data model.
- [x] Gemini runtime URL, timeout, response-size, and output-token settings injected from environment variables, with non-secret defaults in `.env`.
- [x] Atomic persistent Gemini call quota with a daily limit of 20 in the `Europe/Paris` timezone.
- [x] Home dashboard showing persisted Gemini calls used, the daily limit, remaining calls, and a progress bar.
- [x] Server-managed creation and modification timestamps and administrator identifiers for lessons and exercises.
- [x] PHP enums grouped under `src/Enum/`.
- [x] PHPUnit coverage, PHPStan, PHP-CS-Fixer, Symfony container lint, and Twig lint.

Administrators can create courses manually or during lesson generation. Courses can be edited and only empty courses can be deleted. Manual lesson and exercise creation pages are not available.

### Gemini lesson generation

- [x] Authenticated `/admin/lesson-generation` page with subject, course choice or new course name, theme, and level.
- [x] One-lesson JSON contract and strict server-side validation; no exercises or QCMs are generated in this flow.
- [x] Google Gemini `generateContent` adapter using Symfony HttpClient and server-side configuration.
- [x] Session-backed editable preview; changes are revalidated without making another Gemini request.
- [x] Explicit administrator confirmation before saving the lesson.
- [x] Selection of an existing course or creation of a new course only when the administrator confirms the lesson preview.
- [x] Safe handling for missing configuration, transport and HTTP errors, malformed responses, and oversized output.
- [x] Mocked HTTP tests; automated tests do not contact Google.

Individual exercise generation has a separate `/admin/exercise-generation` entry point, but Gemini-backed generation is not implemented there yet. The page identifies this limitation rather than presenting a nonfunctional form.

## Remaining work

- [ ] Verify an end-to-end generation with a real Gemini API key and model available to the configured AI Studio project. Keep credentials in ignored `app/.env.local`; never commit them.
- [ ] Implement independent AI exercise generation on its own page, including its JSON contract, validation, preview, and lesson association. Keep it separate from lesson generation.
- [ ] Define future product requirements before implementing learning progress, exercise attempt history, tutoring, or personalized revision.

Provider costs, quotas, and availability depend on the selected AI Studio project and model. Do not add automatic retries without a bounded policy because each retry may incur provider cost.
