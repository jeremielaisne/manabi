<?php

namespace App\Form;

use App\Entity\Exercise;
use App\Entity\Lesson;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class ExerciseType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('title')
            ->add('type')
            ->add('instruction')
            ->add('question')
            ->add('choices', \Symfony\Component\Form\Extension\Core\Type\TextareaType::class)
            ->add('correctAnswer', \Symfony\Component\Form\Extension\Core\Type\TextareaType::class)
            ->add('explanation')
            ->add('position')
        ;

        $builder->get('choices')->addModelTransformer(
            new CallbackTransformer(
                fn ($choices) => json_encode($choices, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
                fn ($choices) => json_decode($choices, true) ?? []
            )
        );

        $builder->get('correctAnswer')->addModelTransformer(
            new CallbackTransformer(
                fn ($answer) => json_encode($answer, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
                fn ($answer) => json_decode($answer, true) ?? []
            )
        );
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Exercise::class,
        ]);
    }
}
