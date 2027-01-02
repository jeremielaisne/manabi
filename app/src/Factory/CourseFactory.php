<?php

namespace App\Factory;

use App\Entity\Course;
use App\Entity\Subject;
use App\Repository\CourseRepository;
use Symfony\Component\String\Slugger\AsciiSlugger;

final class CourseFactory
{
    public function __construct(private readonly CourseRepository $courseRepository)
    {
    }

    public function createOrReuse(Subject $subject, string $title): Course
    {
        $title = trim($title);
        $slugger = new AsciiSlugger();
        $baseSlug = $slugger->slug($title)->lower()->toString();
        $baseSlug = '' === $baseSlug ? 'course' : $baseSlug;
        $courses = $this->courseRepository->findOrderedForSubject($subject);
        $position = 1;
        foreach ($courses as $existingCourse) {
            if ($slugger->slug($existingCourse->getTitle() ?? '')->lower()->toString() === $baseSlug) {
                return $existingCourse;
            }

            $position = max($position, ($existingCourse->getPosition() ?? 0) + 1);
        }

        $slug = $baseSlug;
        $suffix = 2;
        while (null !== $this->courseRepository->findOneBy(['subject' => $subject, 'slug' => $slug])) {
            $slug = $baseSlug.'-'.$suffix;
            ++$suffix;
        }

        return (new Course())
            ->setTitle($title)
            ->setSlug($slug)
            ->setPosition($position)
            ->setSubject($subject);
    }
}
