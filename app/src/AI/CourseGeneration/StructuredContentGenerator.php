<?php

namespace App\AI\CourseGeneration;

interface StructuredContentGenerator
{
    /** @param array<string, mixed> $schema */
    public function generate(string $instructions, string $input, array $schema): string;
}
