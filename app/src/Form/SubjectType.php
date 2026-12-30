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
            ->add('name')
            ->add('slug')
            ->add('description', null, [
                'required' => false,
            ])
            ->add('icon', null, [
                'required' => false,
            ])
            ->add('isActive')
            ->add('learningDomain', EntityType::class, [
                'class' => LearningDomain::class,
                'choice_label' => 'name',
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
