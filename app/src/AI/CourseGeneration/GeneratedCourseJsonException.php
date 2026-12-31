<?php

namespace App\AI\CourseGeneration;

final class GeneratedCourseJsonException extends \InvalidArgumentException
{
    public const FAILURE_EMPTY = 'empty';
    public const FAILURE_INVALID = 'invalid_json';

    public function __construct(
        public readonly string $failure,
        public readonly int $jsonErrorCode,
        \JsonException $previous,
    ) {
        parent::__construct('La réponse de génération n’est pas un JSON valide.', previous: $previous);
    }
}
