<?php

namespace App\AI\LessonGeneration;

/**
 * @phpstan-type GeneratedLessonData array{
 *     title: string,
 *     introduction: ?string,
 *     content: string,
 *     examples: ?string,
 *     summary: string
 * }
 */
final class LessonGenerationContract
{
    public const LEVELS = ['beginner', 'intermediate', 'advanced'];

    public const MAX_THEME_LENGTH = 500;
    public const MAX_LESSON_TITLE_LENGTH = 150;
    public const MAX_LESSON_INTRODUCTION_LENGTH = 3_000;
    public const MAX_LESSON_CONTENT_LENGTH = 12_000;
    public const MAX_LESSON_EXAMPLES_LENGTH = 6_000;
    public const MAX_LESSON_SUMMARY_LENGTH = 3_000;
    public const MAX_JSON_BYTES = 2_500_000;
    public const MAX_GENERATED_SLUG_LENGTH = 180;

    private function __construct()
    {
    }
}
