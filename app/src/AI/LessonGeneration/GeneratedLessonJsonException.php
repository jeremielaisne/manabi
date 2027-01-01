<?php

namespace App\AI\LessonGeneration;

final class GeneratedLessonJsonException extends \InvalidArgumentException
{
    public const FAILURE_EMPTY = 'empty';
    public const FAILURE_INVALID = 'invalid_json';

    public function __construct(
        public readonly string $failure,
        public readonly int $jsonErrorCode,
        \JsonException $previous,
    ) {
        parent::__construct('lesson_generation.validation.invalid_json', previous: $previous);
    }
}
