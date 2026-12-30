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
            ->add('title')
            ->add('slug')
            ->add('introduction', null, [
                'required' => false,
            ])
            ->add('content', null, [
                'required' => false,
            ])
            ->add('examples', null, [
                'required' => false,
            ])
            ->add('summary', null, [
                'required' => false,
            ])
            ->add('position', IntegerType::class)
            ->add('course', EntityType::class, [
                'class' => Course::class,
                'choice_label' => 'title',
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
