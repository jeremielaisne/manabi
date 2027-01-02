<?php

namespace App\Form;

use App\AI\LessonGeneration\LessonGenerationParameters;
use App\Entity\Course;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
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
            ->add('course', ChoiceType::class, [
                'choices' => [...array_values($options['courses']), LessonGenerationParameters::CREATE_NEW_COURSE],
                'choice_label' => static fn (Course|string $choice): string => $choice instanceof Course
                    ? $choice->getTitle() ?? ''
                    : 'lesson_generation.create_new_course_option',
                'choice_value' => static fn (Course|string|null $choice): ?string => $choice instanceof Course
                    ? (string) $choice->getId()
                    : $choice,
                'choice_attr' => static fn (Course|string $choice): array => $choice instanceof Course
                    ? ['data-subject-id' => $choice->getSubject()?->getId()]
                    : ['data-create-new-course' => 'true'],
                'choice_translation_domain' => 'messages',
                'label' => 'lesson_generation.course',
                'placeholder' => 'lesson_generation.course_placeholder',
                'required' => false,
                'help' => 'lesson_generation.course_help',
            ])
            ->add('new_course_title', TextType::class, [
                'label' => 'lesson_generation.new_course_title',
                'required' => false,
                'attr' => ['maxlength' => 150],
                'help' => 'lesson_generation.new_course_help',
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
