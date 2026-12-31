# Manabi – AI Integration

## Current state

AI is a long-term product direction for Manabi. The repository currently contains the local foundations for generating one course for an existing subject, under `app/src/AI/CourseGeneration/`:

| Class | Current responsibility |
|---|---|
| `GenerationParameters` | Holds the subject and requested theme, level, lesson count, and exercises per lesson; Symfony constraints validate these inputs. |
| `GenerationContract` | Centralizes the supported levels, exercise type, numeric ranges, string limits, and JSON byte limit used by generation. |
| `GeneratedCourseJsonValidator` | Decodes and validates the provider-shaped JSON, rejects unknown or missing fields and invalid types, checks the requested counts, sequential positions and single-answer QCM consistency, and returns normalized PHP arrays. |
| `GeneratedCourseFactory` | Converts normalized data and parameters to a complete `Course → Lesson → Exercise` graph in memory. It creates slugs and positions in the application and synchronizes entity associations. |

Unit tests for these classes are in `app/tests/AI/CourseGeneration/`. The validator and factory do not call an external service. The factory reads the subject's existing courses through `CourseRepository` to assign the next course position, but it does not persist or flush entities.

The following user-facing and integration capabilities are **not implemented yet**:

- An administration form or route for requesting course generation.
- A prompt builder or provider abstraction.
- HTTP communication with an AI provider.
- Preview/edit screens and confirmed persistence of generated content.
- AI tutoring, learner-result analysis, or personalized revision.

## First generation scope

The first increment targets a complete course for an existing `Subject`: a title and description, a configured number of ordered lessons, and single-answer multiple-choice exercises for each lesson. Generation parameters are a subject, a required theme (up to 500 characters), a level (`beginner`, `intermediate`, or `advanced`), 3–8 lessons, and 3–5 exercises per lesson.

The exact response contract is implemented in `GenerationContract` and enforced by `GeneratedCourseJsonValidator`; that code is the source of truth. In particular, lesson `examples` is a nullable string, the exercise type is `multiple_choice`, each QCM has 3–5 distinct string choices, and `correctAnswer` contains exactly one offered choice. Positions must be sequential. Unknown keys and malformed, oversized, incomplete, or inconsistent responses are rejected. The contract does not accept Doctrine identifiers, slugs, or relation objects from a provider. The application supplies those when constructing entities.

The provider should receive only the generation inputs needed for the request. They should be represented as a stable application-owned prompt/input structure: selected subject context, theme, level, lesson count, and exercises per lesson. The requested counts must determine the exact output counts; level must influence vocabulary, concepts, examples, and progression. Provider output must pass the existing validator before it is offered for review.

For the English subject, generated example sentences and exercise sentences should be in English, with pedagogical explanations in French where appropriate. This is a content-quality requirement for the prompt and review process; the current structural validator does not verify language correctness or pedagogical quality.

## Recommended implementation sequence

1. Build the authenticated administration form and validate the selected existing subject, theme, level, lesson count, and exercises per lesson. The parameter model and its constraints already exist, but there is no form or route.
2. Integrate the AI provider in a service independent of the interface. It should accept validated generation inputs and return provider output without knowing about HTTP form or Twig details.
3. Connect the form to the service. Enforce the response size limit, validate and normalize the output with `GeneratedCourseJsonValidator`, then construct the graph with `GeneratedCourseFactory`.
4. Build the preview and editing flow around actual generated content.
5. Persist the final graph only after the administrator explicitly confirms.

This order avoids building a preview against fake data that would later need to be adapted. The parameter model, response validator, and entity factory support parts of this sequence; the form, provider service, integration, preview, editing, and persistence workflow are not implemented. Add focused tests as each step is delivered.

No additional Doctrine entity is currently justified. The existing `Course`, `Lesson`, and `Exercise` entities can represent the first generated result. Persisting generation jobs, retry histories, learner progress, or feedback may call for new data modeling later, but only when a concrete workflow requires durable records.

## Provider boundary and prompts

Keep provider-specific HTTP, authentication headers, response parsing, timeout behavior, and error mapping outside controllers and entities. A small application-facing boundary can be introduced when a provider is selected. Keep the generation contract and entity construction independent of the provider so changing vendors does not change domain behavior. Avoid creating a broad abstraction or multiple generator services before there is a second concrete use case.

Prompts should be assembled server-side from validated parameters and clear pedagogical constraints. Treat provider output as untrusted input even when using a provider's structured-output feature: run the existing validator locally. Structural validity does not prove factual correctness, language correctness, or educational quality, so the preview must let the administrator correct content.

## Errors, limits, and secrets

Provider/API integration should distinguish connection and timeout failures, rate limits, provider errors, and invalid generated output. Show the administrator a useful, non-sensitive message; do not expose credentials, raw provider diagnostics, or learner-facing technical traces. Do not retry every failure automatically: retries can duplicate costs and should be bounded and limited to suitable transient failures.

Keep API credentials server-side in local ignored environment configuration or Symfony Secrets. Never commit a real key or expose it to Twig or browser JavaScript. Apply request timeouts and proportionate usage controls. The local validator already limits the JSON response to 2,500,000 bytes before decoding; any provider integration should retain that check and also respect provider token and request limits.

## Roadmap beyond generation

After a reviewed generation-and-save flow is working, Manabi can grow toward its central AI vision:

- AI tutoring that explains concepts and responds in the context of a lesson.
- Tracking learner answers and results where a concrete progress feature needs them.
- Identifying knowledge gaps from observed results.
- Recommending targeted exercises and revisions.
- Adjusting learning content and difficulty progressively.

These features need product decisions and, for result tracking, likely additional persistence design. They are future work and are not represented by the current generation classes.
