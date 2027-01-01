<?php

namespace App\Tests\AI\LessonGeneration;

use App\AI\LessonGeneration\GeneratedLessonFactory;
use App\Entity\Course;
use App\Entity\Lesson;
use PHPUnit\Framework\TestCase;

final class GeneratedLessonFactoryTest extends TestCase
{
    public function testCreatesSingleLessonAndAppendsItToItsCourse(): void
    {
        $course = (new Course())->setTitle('Cours')->setSlug('cours')->setPosition(1);
        $existingLesson = (new Lesson())->setTitle('Déjà présente')->setSlug('deja-presente')->setPosition(4);
        $course->addLesson($existingLesson);

        $lesson = (new GeneratedLessonFactory())->create([
            'title' => 'Le prétérit',
            'introduction' => null,
            'content' => 'Contenu.',
            'examples' => 'Exemple.',
            'summary' => 'Résumé.',
        ], $course);

        self::assertSame($course, $lesson->getCourse());
        self::assertSame(5, $lesson->getPosition());
        self::assertSame('le-preterit', $lesson->getSlug());
        self::assertCount(2, $course->getLessons());
        self::assertSame('Contenu.', $lesson->getContent());
    }
}
