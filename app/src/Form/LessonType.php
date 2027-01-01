<?php

namespace App\Form;

use App\Entity\Course;
use App\Entity\Lesson;
use App\Repository\CourseRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class LessonType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('title', null, [
                'label' => 'lesson.title_label',
            ])
            ->add('slug', null, [
                'label' => 'lesson.slug',
            ])
            ->add('introduction', null, [
                'label' => 'lesson.introduction',
                'required' => false,
            ])
            ->add('content', null, [
                'label' => 'lesson.content',
                'required' => false,
            ])
            ->add('examples', null, [
                'label' => 'lesson.examples',
                'required' => false,
            ])
            ->add('summary', null, [
                'label' => 'lesson.summary',
                'required' => false,
            ])
            ->add('position', IntegerType::class, [
                'label' => 'lesson.position',
            ])
            ->add('course', EntityType::class, [
                'class' => Course::class,
                'choice_label' => 'title',
                'label' => 'lesson.course',
                'query_builder' => static fn (CourseRepository $repository) => $repository->createQueryBuilder('course')
                    ->orderBy('course.title', 'ASC')
                    ->addOrderBy('course.id', 'ASC'),
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Lesson::class,
        ]);
    }
}
