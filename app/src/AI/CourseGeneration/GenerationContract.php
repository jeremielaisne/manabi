<?php

namespace App\AI\CourseGeneration;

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

    public const EXERCISE_TYPE_MULTIPLE_CHOICE = 'multiple_choice';

    private function __construct()
    {
    }
}
