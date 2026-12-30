<?php

namespace App\Form;

use App\Entity\Course;
use App\Entity\Subject;
use App\Repository\SubjectRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class CourseType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('title')
            ->add('slug')
            ->add('description', null, [
                'required' => false,
            ])
            ->add('position', IntegerType::class)
            ->add('subject', EntityType::class, [
                'class' => Subject::class,
                'choice_label' => 'id',
                'query_builder' => static fn (SubjectRepository $repository) => $repository->createQueryBuilder('subject')
                    ->orderBy('subject.name', 'ASC')
                    ->addOrderBy('subject.id', 'ASC'),
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Course::class,
        ]);
    }
}
