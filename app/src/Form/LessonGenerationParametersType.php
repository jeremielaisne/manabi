<?php

namespace App\Form;

use App\AI\LessonGeneration\GenerationLevel;
use App\AI\LessonGeneration\LessonGenerationContract;
use App\AI\LessonGeneration\LessonGenerationParameters;
use App\Entity\Subject;
use App\Enum\SubjectUrlSlug;
use App\Repository\SubjectRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class LessonGenerationParametersType extends AbstractType
{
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
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => LessonGenerationParameters::class,
        ]);
    }
}
