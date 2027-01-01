<?php

namespace App\Form;

use App\Entity\LearningDomain;
use App\Entity\Subject;
use App\Repository\LearningDomainRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class SubjectType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', null, [
                'label' => 'subject.name',
            ])
            ->add('slug', null, [
                'label' => 'subject.slug',
            ])
            ->add('description', null, [
                'label' => 'subject.description',
                'required' => false,
            ])
            ->add('icon', null, [
                'label' => 'subject.icon',
                'required' => false,
            ])
            ->add('isActive', null, [
                'label' => 'subject.active',
            ])
            ->add('learningDomain', EntityType::class, [
                'class' => LearningDomain::class,
                'choice_label' => 'name',
                'label' => 'subject.learning_domain',
                'query_builder' => static fn (LearningDomainRepository $repository) => $repository->createQueryBuilder('domain')
                    ->orderBy('domain.name', 'ASC')
                    ->addOrderBy('domain.id', 'ASC'),
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Subject::class,
        ]);
    }
}
