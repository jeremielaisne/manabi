<?php

namespace App\Form;

use App\AI\CourseGeneration\GenerationContract;
use App\AI\CourseGeneration\GenerationParameters;
use App\Entity\Subject;
use App\Repository\SubjectRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class CourseGenerationParametersType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('subject', EntityType::class, [
                'class' => Subject::class,
                'choice_label' => 'name',
                'placeholder' => 'Sélectionner une matière',
                'query_builder' => static fn (SubjectRepository $repository) => $repository->createQueryBuilder('subject')
                    ->orderBy('subject.name', 'ASC')
                    ->addOrderBy('subject.id', 'ASC'),
                'label' => 'Matière',
            ])
            ->add('theme', TextType::class, [
                'label' => 'Thème du cours',
                'attr' => [
                    'maxlength' => GenerationContract::MAX_THEME_LENGTH,
                    'placeholder' => 'Ex. Le prétérit en anglais',
                ],
            ])
            ->add('level', ChoiceType::class, [
                'choices' => [
                    'Débutant' => GenerationContract::LEVELS[0],
                    'Intermédiaire' => GenerationContract::LEVELS[1],
                    'Avancé' => GenerationContract::LEVELS[2],
                ],
                'choice_translation_domain' => false,
                'placeholder' => 'Sélectionner un niveau',
                'label' => 'Niveau',
            ])
            ->add('lessonCount', IntegerType::class, [
                'label' => 'Nombre de leçons',
                'attr' => [
                    'min' => GenerationContract::MIN_LESSONS,
                    'max' => GenerationContract::MAX_LESSONS,
                    'step' => 1,
                ],
            ])
            ->add('exercisesPerLesson', IntegerType::class, [
                'label' => 'Nombre de QCM par leçon',
                'attr' => [
                    'min' => GenerationContract::MIN_EXERCISES_PER_LESSON,
                    'max' => GenerationContract::MAX_EXERCISES_PER_LESSON,
                    'step' => 1,
                ],
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => GenerationParameters::class,
        ]);
    }
}
