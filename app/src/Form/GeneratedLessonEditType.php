<?php

namespace App\Form;

use App\Entity\Course;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class GeneratedLessonEditType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('title', TextType::class, [
                'label' => 'lesson.title_label',
            ])
            ->add('introduction', TextareaType::class, [
                'label' => 'lesson.introduction',
                'required' => false,
                'empty_data' => null,
            ])
            ->add('content', TextareaType::class, [
                'label' => 'lesson.content',
            ])
            ->add('examples', TextareaType::class, [
                'label' => 'lesson.examples',
                'required' => false,
                'empty_data' => null,
            ])
            ->add('summary', TextareaType::class, [
                'label' => 'lesson.summary',
            ])
        ;

        $builder
            ->add('course', EntityType::class, [
                'class' => Course::class,
                'choices' => $options['courses'],
                'choice_label' => 'title',
                'label' => 'lesson_generation.course',
                'placeholder' => 'lesson_generation.course_placeholder',
                'required' => false,
            ])
            ->add('create_new_course', CheckboxType::class, [
                'label' => 'lesson_generation.create_new_course',
                'required' => false,
            ])
            ->add('new_course_title', TextType::class, [
                'label' => 'lesson_generation.new_course_title',
                'required' => false,
                'attr' => ['maxlength' => 150],
            ])
            ->add('update', SubmitType::class, [
                'label' => 'lesson_generation.update_preview',
            ])
            ->add('save', SubmitType::class, [
                'label' => 'lesson_generation.save_lesson',
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => null,
            'courses' => [],
        ]);
        $resolver->setAllowedTypes('courses', 'array');
    }
}
