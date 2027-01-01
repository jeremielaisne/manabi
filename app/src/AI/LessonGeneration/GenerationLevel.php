<?php

namespace App\AI\LessonGeneration;

enum GenerationLevel: string
{
    case Beginner = 'beginner';
    case Intermediate = 'intermediate';
    case Advanced = 'advanced';
}
