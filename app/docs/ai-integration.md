# Manabi – AI Integration

## Current state

AI is a long-term product direction for Manabi. The repository currently contains the local foundations for generating one course for an existing subject, under `app/src/AI/CourseGeneration/`:

| Class | Current responsibility |
|---|---|
| `GenerationParameters` | Holds the subject and requested theme, level, lesson count, and exercises per lesson; Symfony constraints validate these inputs. |
| `GenerationContract` | Centralizes the supported levels, exercise type, numeric ranges, string limits, and JSON byte limit used by generation. |
| `GeneratedCourseJsonValidator` | Decodes and validates the provider-shaped JSON, rejects unknown or missing fields and invalid types, checks the requested counts, sequential positions and single-answer QCM consistency, and returns normalized PHP arrays. |
| `GeneratedCourseFactory` | Converts normalized data and parameters to a complete `Course → Lesson → Exercise` graph in memory. It creates slugs and positions in the application and synchronizes entity associations. |
| `OpenAiResponsesClient` | Sends server-side requests to the OpenAI Responses API using Symfony HttpClient. It has no Doctrine dependency, limits response bytes, and converts network/provider failures into safe application errors. |
| `CourseGenerationService` | Validates parameters, builds pedagogical instructions and input from the selected subject and requested values, calls the adapter, then validates and returns normalized generated data. |

Unit tests for these classes are in `app/tests/AI/CourseGeneration/`. HTTP tests use Symfony's mock client; they do not call OpenAI. The real provider call has not been verified because no real API key is used in automated checks. The validator and factory do not call an external service. The factory reads the subject's existing courses through `CourseRepository` to assign the next course position, but it does not persist or flush entities; the current generation flow does not call the factory.

The following user-facing and verification capabilities are **not completed yet**:

- Preview/edit screens and confirmed persistence of generated content.
- A verified real request using a valid OpenAI API key and configured account/model.
- AI tutoring, learner-result analysis, or personalized revision.

## First generation scope

The first increment targets a complete course for an existing `Subject`: a title and description, a configured number of ordered lessons, and single-answer multiple-choice exercises for each lesson. Generation parameters are a subject, a required theme (up to 500 characters), a level (`beginner`, `intermediate`, or `advanced`), 3–8 lessons, and 3–5 exercises per lesson.

The exact response contract is implemented in `GenerationContract` and enforced by `GeneratedCourseJsonValidator`; that code is the source of truth. In particular, lesson `examples` is a nullable string, the exercise type is `multiple_choice`, each QCM has 3–5 distinct string choices, and `correctAnswer` contains exactly one offered choice. Positions must be sequential. Unknown keys and malformed, oversized, incomplete, or inconsistent responses are rejected. The contract does not accept Doctrine identifiers, slugs, or relation objects from a provider. The application supplies those when constructing entities.

The provider should receive only the generation inputs needed for the request. They should be represented as a stable application-owned prompt/input structure: selected subject context, theme, level, lesson count, and exercises per lesson. The requested counts must determine the exact output counts; level must influence vocabulary, concepts, examples, and progression. Provider output must pass the existing validator before it is offered for review.

For the English subject, generated example sentences and exercise sentences should be in English, with pedagogical explanations in French where appropriate. This is a content-quality requirement for the prompt and review process; the current structural validator does not verify language correctness or pedagogical quality.

## Current administration flow and next steps

The authenticated administration form and its server-side validation are implemented at `/admin/course-generation`. A valid submission calls `CourseGenerationService`; the service sends the requested subject, theme, level, and counts to the OpenAI Responses API using `OpenAiResponsesClient` and a strict JSON Schema generated from `GenerationContract`. It validates the returned text again with `GeneratedCourseJsonValidator` and gives the normalized array back to the controller. The controller passes that array to the current Twig response only to show a success state; it does not render a course preview, save data, or invoke `GeneratedCourseFactory`.

The remaining sequence is:

1. Make a real OpenAI call with a locally configured key and verify the configured model/account can generate a conforming course.
2. Build preview and editing around the validated in-memory result.
3. Persist the edited graph only after explicit administrator confirmation.

No generated draft is written to the database or session. A GET of the page does not call the provider. Submitting the form again is a new paid provider request, so avoid resubmitting a successful POST while preview/handoff is not implemented.

No additional Doctrine entity is currently justified. The existing `Course`, `Lesson`, and `Exercise` entities can represent the first generated result. Persisting generation jobs, retry histories, learner progress, or feedback may call for new data modeling later, but only when a concrete workflow requires durable records.

## Provider boundary and prompts

Provider-specific HTTP, authorization headers, Responses API envelope parsing, timeout behavior, and error mapping live in `OpenAiResponsesClient`, not in controllers or entities. `CourseGenerationService` owns prompt construction and delegates the request schema to `GenerationContract`; `GeneratedCourseJsonValidator` remains the authoritative business-rule check. This is intentionally a small OpenAI-only implementation; no provider framework or alternative adapter is currently justified.

Prompts should be assembled server-side from validated parameters and clear pedagogical constraints. Treat provider output as untrusted input even when using a provider's structured-output feature: run the existing validator locally. Structural validity does not prove factual correctness, language correctness, or educational quality, so the preview must let the administrator correct content.

## Errors, limits, and secrets

The implementation distinguishes missing local configuration, network errors, HTTP authentication failures, rate limits/quotas, server errors, malformed Responses API envelopes, refusals, incomplete responses, oversized responses, and contract-invalid generated JSON. The UI shows a generic error and provider response bodies are not shown or logged. There are no automatic retries, so a failed submission does not silently trigger extra cost.

The committed `app/.env` contains only an empty `OPENAI_API_KEY` default and the default model name. Put the real key in ignored `app/.env.local` (see the development guide), never in tracked files. The adapter uses a 180-second network timeout, a 240-second total duration, a fixed output-token ceiling, and a bounded response envelope; the existing validator independently limits generated JSON to 2,500,000 bytes before decoding. The Responses API request sets `store` to `false`. Provider-side account quotas and costs still apply.

## Roadmap beyond generation

After a reviewed generation-and-save flow is working, Manabi can grow toward its central AI vision:

- AI tutoring that explains concepts and responds in the context of a lesson.
- Tracking learner answers and results where a concrete progress feature needs them.
- Identifying knowledge gaps from observed results.
- Recommending targeted exercises and revisions.
- Adjusting learning content and difficulty progressively.

These features need product decisions and, for result tracking, likely additional persistence design. They are future work and are not represented by the current generation classes.
