<?php

namespace App\AI\CourseGeneration;

/**
 * @phpstan-type GeneratedExerciseData array{
 *     title: string,
 *     type: string,
 *     instruction: ?string,
 *     question: string,
 *     choices: list<string>,
 *     correctAnswer: list<string>,
 *     explanation: ?string,
 *     position: int
 * }
 * @phpstan-type GeneratedLessonData array{
 *     title: string,
 *     introduction: ?string,
 *     content: string,
 *     examples: ?string,
 *     summary: string,
 *     position: int,
 *     exercises: list<GeneratedExerciseData>
 * }
 * @phpstan-type GeneratedCourseData array{
 *     course: array{title: string, description: ?string},
 *     lessons: list<GeneratedLessonData>
 * }
 */
final class GenerationContract
{
    public const LEVELS = ['beginner', 'intermediate', 'advanced'];

    public const MIN_LESSONS = 3;
    public const MAX_LESSONS = 8;
    public const MIN_EXERCISES_PER_LESSON = 3;
    public const MAX_EXERCISES_PER_LESSON = 5;
    public const MIN_CHOICES = 3;
    public const MAX_CHOICES = 5;

    public const MAX_THEME_LENGTH = 500;
    public const MAX_COURSE_TITLE_LENGTH = 150;
    public const MAX_COURSE_DESCRIPTION_LENGTH = 2_000;
    public const MAX_LESSON_TITLE_LENGTH = 150;
    public const MAX_LESSON_INTRODUCTION_LENGTH = 3_000;
    public const MAX_LESSON_CONTENT_LENGTH = 12_000;
    public const MAX_LESSON_EXAMPLES_LENGTH = 6_000;
    public const MAX_LESSON_SUMMARY_LENGTH = 3_000;
    public const MAX_EXERCISE_TITLE_LENGTH = 150;
    public const MAX_EXERCISE_TYPE_LENGTH = 50;
    public const MAX_EXERCISE_INSTRUCTION_LENGTH = 500;
    public const MAX_EXERCISE_QUESTION_LENGTH = 1_000;
    public const MAX_CHOICE_LENGTH = 500;
    public const MAX_EXERCISE_EXPLANATION_LENGTH = 2_000;
    public const MAX_JSON_BYTES = 2_500_000;
    public const MAX_GENERATED_SLUG_LENGTH = 180;

    public const EXERCISE_TYPE_MULTIPLE_CHOICE = 'multiple_choice';

    /** @return array<string, mixed> */
    public static function structuredOutputSchema(int $lessonCount, int $exercisesPerLesson): array
    {
        $exercise = self::objectSchema([
            'title' => self::stringSchema(self::MAX_EXERCISE_TITLE_LENGTH),
            'type' => ['type' => 'string', 'enum' => [self::EXERCISE_TYPE_MULTIPLE_CHOICE]],
            'instruction' => self::nullableStringSchema(self::MAX_EXERCISE_INSTRUCTION_LENGTH),
            'question' => self::stringSchema(self::MAX_EXERCISE_QUESTION_LENGTH),
            'choices' => [
                'type' => 'array',
                'minItems' => self::MIN_CHOICES,
                'maxItems' => self::MAX_CHOICES,
                'items' => self::stringSchema(self::MAX_CHOICE_LENGTH),
            ],
            'correctAnswer' => [
                'type' => 'array',
                'minItems' => 1,
                'maxItems' => 1,
                'items' => self::stringSchema(self::MAX_CHOICE_LENGTH),
            ],
            'explanation' => self::nullableStringSchema(self::MAX_EXERCISE_EXPLANATION_LENGTH),
            'position' => ['type' => 'integer', 'minimum' => 1],
        ]);

        $lesson = self::objectSchema([
            'title' => self::stringSchema(self::MAX_LESSON_TITLE_LENGTH),
            'introduction' => self::nullableStringSchema(self::MAX_LESSON_INTRODUCTION_LENGTH),
            'content' => self::stringSchema(self::MAX_LESSON_CONTENT_LENGTH),
            'examples' => self::nullableStringSchema(self::MAX_LESSON_EXAMPLES_LENGTH),
            'summary' => self::stringSchema(self::MAX_LESSON_SUMMARY_LENGTH),
            'position' => ['type' => 'integer', 'minimum' => 1],
            'exercises' => [
                'type' => 'array',
                'minItems' => $exercisesPerLesson,
                'maxItems' => $exercisesPerLesson,
                'items' => $exercise,
            ],
        ]);

        return self::objectSchema([
            'course' => self::objectSchema([
                'title' => self::stringSchema(self::MAX_COURSE_TITLE_LENGTH),
                'description' => self::nullableStringSchema(self::MAX_COURSE_DESCRIPTION_LENGTH),
            ]),
            'lessons' => [
                'type' => 'array',
                'minItems' => $lessonCount,
                'maxItems' => $lessonCount,
                'items' => $lesson,
            ],
        ]);
    }

    /** @param array<string, mixed> $properties
     * @return array<string, mixed>
     */
    private static function objectSchema(array $properties): array
    {
        return [
            'type' => 'object',
            'properties' => $properties,
            'required' => array_keys($properties),
            'additionalProperties' => false,
        ];
    }

    /** @return array<string, string|int> */
    private static function stringSchema(int $maxLength): array
    {
        return ['type' => 'string', 'maxLength' => $maxLength];
    }

    /** @return array<string, mixed> */
    private static function nullableStringSchema(int $maxLength): array
    {
        return [
            'anyOf' => [
                self::stringSchema($maxLength),
                ['type' => 'null'],
            ],
        ];
    }

    private function __construct()
    {
    }
}
