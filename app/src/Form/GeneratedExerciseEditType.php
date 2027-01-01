<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class GeneratedExerciseEditType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('title', TextType::class, [
                'label' => 'Titre de l’exercice',
            ])
            ->add('instruction', TextType::class, [
                'label' => 'Consigne',
                'required' => false,
                'empty_data' => null,
            ])
            ->add('question', TextType::class, [
                'label' => 'Question',
            ])
            ->add('choices', CollectionType::class, [
                'entry_type' => TextType::class,
                'entry_options' => ['label' => false],
                'allow_add' => false,
                'allow_delete' => false,
                'label' => 'Choix de réponses',
            ])
            ->add('correctAnswer', TextType::class, [
                'label' => 'Bonne réponse',
                'help' => 'La réponse doit correspondre exactement à l’un des choix.',
            ])
            ->add('explanation', TextType::class, [
                'label' => 'Explication',
                'required' => false,
                'empty_data' => null,
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => null,
        ]);
    }
}
