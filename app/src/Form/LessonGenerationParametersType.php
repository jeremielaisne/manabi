<?php

namespace App\Form;

use App\AI\LessonGeneration\LessonGenerationContract;
use App\AI\LessonGeneration\LessonGenerationParameters;
use App\Entity\Course;
use App\Entity\Subject;
use App\Enum\GenerationLevel;
use App\Enum\SubjectUrlSlug;
use App\Repository\CourseRepository;
use App\Repository\SubjectRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class LessonGenerationParametersType extends AbstractType
{
    public function __construct(
        private readonly CourseRepository $courseRepository,
        private readonly SubjectRepository $subjectRepository,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('subject', EntityType::class, [
                'class' => Subject::class,
                'choice_label' => static fn (Subject $subject): string => SubjectUrlSlug::fromDatabaseSlug($subject->getSlug())?->translationKey() ?? $subject->getName() ?? '',
                'choice_translation_domain' => 'messages',
                'placeholder' => 'lesson_generation.subject_placeholder',
                'query_builder' => static fn (SubjectRepository $repository) => $repository->createQueryBuilder('subject')
                    ->orderBy('subject.name', 'ASC')
                    ->addOrderBy('subject.id', 'ASC'),
                'label' => 'lesson_generation.subject',
            ])
            ->add('course', ChoiceType::class, $this->courseFieldOptions($this->courseRepository->findAllOrdered()))
            ->add('newCourseTitle', TextType::class, [
                'label' => 'lesson_generation.new_course_title',
                'required' => false,
                'attr' => ['maxlength' => 150],
                'help' => 'lesson_generation.new_course_help',
            ])
            ->add('theme', TextType::class, [
                'label' => 'lesson_generation.theme',
                'attr' => [
                    'maxlength' => LessonGenerationContract::MAX_THEME_LENGTH,
                    'placeholder' => 'lesson_generation.theme_placeholder',
                ],
            ])
            ->add('level', EnumType::class, [
                'class' => GenerationLevel::class,
                'choice_label' => static fn (GenerationLevel $level): string => 'lesson_generation.level.'.$level->value,
                'choice_translation_domain' => 'messages',
                'placeholder' => 'lesson_generation.level_placeholder',
                'label' => 'lesson_generation.level_label',
            ])
        ;

        $builder->addEventListener(FormEvents::PRE_SUBMIT, function (FormEvent $event): void {
            $submittedData = $event->getData();
            $subjectId = is_array($submittedData) ? ($submittedData['subject'] ?? null) : null;
            $subject = is_string($subjectId) && ctype_digit($subjectId)
                ? $this->subjectRepository->find((int) $subjectId)
                : null;
            $courses = $subject instanceof Subject
                ? $this->courseRepository->findOrderedForSubject($subject)
                : [];

            $event->getForm()->add('course', ChoiceType::class, $this->courseFieldOptions($courses));
        });
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => LessonGenerationParameters::class,
        ]);
    }

    /**
     * @param list<Course> $courses
     *
     * @return array<string, mixed>
     */
    private function courseFieldOptions(array $courses): array
    {
        $choices = [...$courses, LessonGenerationParameters::CREATE_NEW_COURSE];

        return [
            'choices' => $choices,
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
        ];
    }
}
