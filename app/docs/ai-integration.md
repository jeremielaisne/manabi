# Manabi – AI Integration

## 1. Overview

Artificial Intelligence is a key planned feature of Manabi.

The objective is to generate personalized educational content based on the learner's objectives, current level, available study time, and learning preferences.

AI will help create complete learning programs, including courses, lessons, and interactive exercises.

The integration will be designed to remain independent of any specific AI provider.

## 2. Main Objectives

The AI integration should be able to:

- Generate complete learning programs.
- Create structured courses and lessons.
- Generate exercises adapted to lesson content.
- Provide explanations and corrections.
- Adapt educational content to the learner's level.
- Suggest additional exercises based on learning difficulties.
- Support different learning subjects, including languages and music.

## 3. Learning Program Generation

The main workflow is based on generating a complete learning program from a user-defined objective.

### User Input

The learner provides information such as:

| Parameter | Description | Example |
|---|---|---|
| Subject | Learning discipline | English |
| Objective | Desired learning outcome | Improve everyday conversation |
| Current level | Starting level | A2 |
| Target level | Desired level | B1 |
| Available time | Study duration | 20 minutes per day |
| Duration | Overall learning period | 3 months |
| Preferences | Learning preferences | More practical exercises |

These parameters will be used to generate a structured learning program.

### Generation Workflow

```text id="a6q5p3"
User defines learning objective
            |
            v
    AI generates program
            |
            v
   Structured content
            |
            v
    User reviews content
            |
            v
   User edits if necessary
            |
            v
     User approves
            |
            v
   Save to the database
```

The generated program should contain:

- One or more courses.
- Ordered lessons.
- Educational content.
- Examples and explanations.
- Exercises associated with each lesson.

## 4. AI Service Architecture

AI-related operations should be isolated in a dedicated service layer.

Proposed structure:

```text id="q7q2f1"
src/
└── Service/
    └── AI/
        ├── AiService.php
        ├── CourseGenerator.php
        ├── ExerciseGenerator.php
        ├── PromptBuilder.php
        ├── ContentValidator.php
        └── Provider/
            ├── AIProviderInterface.php
            └── OpenAIProvider.php
```

This structure is a proposed future organization.

### AIProviderInterface

Defines a common contract for AI providers.

Its purpose is to allow different AI services to be integrated without changing the application's business logic.

### OpenAIProvider

Will implement the provider interface and communicate with the OpenAI API.

Other providers may be added later.

### CourseGenerator

Responsible for generating structured learning programs.

It will receive learning objectives and return structured course content.

### ExerciseGenerator

Responsible for generating exercises based on lesson content.

### PromptBuilder

Responsible for constructing consistent prompts using learner information and educational requirements.

### ContentValidator

Responsible for checking generated content before it can be saved.

## 5. Structured AI Responses

AI-generated content should follow a predefined JSON structure.

Example:

```json
{
    "course": {
        "title": "English for Everyday Conversations",
        "description": "A beginner-friendly English course.",
        "lessons": [
            {
                "title": "Introducing Yourself",
                "introduction": "Learn how to introduce yourself.",
                "content": "Basic expressions used when meeting someone.",
                "examples": [
                    "Hello, my name is John.",
                    "Nice to meet you."
                ],
                "summary": "Learn basic self-introduction expressions.",
                "exercises": [
                    {
                        "title": "Choose the correct expression",
                        "type": "multiple_choice",
                        "question": "How do you introduce yourself?",
                        "choices": [
                            "My name is John.",
                            "See you tomorrow.",
                            "Good night."
                        ],
                        "correctAnswer": [
                            "My name is John."
                        ],
                        "explanation": "This expression is used to introduce yourself."
                    }
                ]
            }
        ]
    }
}
```

The JSON structure is an illustrative target format and may evolve.

## 6. Content Validation

AI-generated content must never be saved directly without validation.

The application should validate:

- JSON structure.
- Required fields.
- Supported exercise types.
- Data types.
- Content length.
- Correct answer format.
- Relationships between courses, lessons, and exercises.

Invalid responses should be rejected or handled through a controlled retry mechanism.

The user must be able to review and modify the generated content before saving it.

## 7. Data Persistence

Once approved, generated content will be converted into Doctrine entities.

The expected process is:

1. Validate the generated response.
2. Create the Course entity.
3. Create associated Lesson entities.
4. Create associated Exercise entities.
5. Assign relationships.
6. Persist the entities using Doctrine.
7. Save everything in a database transaction.

Generated content should be stored in the database.

The AI API should not be called every time a course or lesson is displayed.

## 8. Exercise Generation

The AI integration should support several exercise formats.

Planned formats include:

| Type | Description |
|---|---|
| Multiple Choice | Select one or more correct answers. |
| True or False | Determine whether a statement is correct. |
| Translation | Translate a sentence or expression. |
| Fill in the Blanks | Complete a sentence with missing words. |
| Free Text | Write an answer in the learner's own words. |
| Reading Comprehension | Answer questions about a text. |
| Word Matching | Match words with their meanings or translations. |

The exercise data model should remain flexible enough to support these formats.

Different exercise types may require different answer validation strategies.

## 9. Answer Correction and Feedback

AI may also be used to evaluate answers that cannot be checked with simple predefined comparisons.

Examples include:

- Translation exercises.
- Free-text answers.
- Written language exercises.
- Open-ended explanations.

The correction process should distinguish between:

- Exact answer validation.
- Acceptable alternative answers.
- Semantic evaluation.
- Grammar and vocabulary feedback.

For subjective answers, AI-generated feedback should be treated as an evaluation rather than an absolute truth.

The application should provide useful explanations and allow the learner to understand mistakes.

## 10. Security and API Configuration

API credentials must never be committed to Git.

They should be stored using environment variables or Symfony Secrets.

Example:

```dotenv
OPENAI_API_KEY=your_api_key
```

The application must:

- Keep API keys server-side.
- Never expose credentials in frontend JavaScript.
- Handle API errors safely.
- Avoid logging sensitive information.
- Apply appropriate request limits.
- Monitor API usage and costs.

## 11. Cost and Performance Considerations

AI requests may involve significant processing time and cost.

The integration should consider:

- Generating content only when requested.
- Storing approved results.
- Avoiding unnecessary repeated API calls.
- Handling timeouts.
- Limiting generated content size.
- Providing clear feedback while generation is running.

Generated learning content should remain available even when the AI provider is temporarily unavailable.

## 12. Future Improvements

Potential improvements include:

- Personalized learning recommendations.
- Automatic difficulty adjustment.
- Adaptive exercise generation.
- Weakness detection.
- Spaced repetition.
- AI-assisted conversation practice.
- Pronunciation evaluation.
- Learning progress analysis.

The AI integration will be implemented progressively, starting with complete learning program generation.