<?php

namespace App\Form;

use App\Entity\Course;
use App\Entity\Subject;
use App\Enum\SubjectUrlSlug;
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
            ->add('title', null, [
                'label' => 'course.title',
            ])
            ->add('slug', null, [
                'label' => 'course.slug',
            ])
            ->add('description', null, [
                'label' => 'course.description',
                'required' => false,
            ])
            ->add('position', IntegerType::class, [
                'label' => 'course.position',
            ])
            ->add('subject', EntityType::class, [
                'class' => Subject::class,
                'choice_label' => static fn (Subject $subject): string => SubjectUrlSlug::fromDatabaseSlug($subject->getSlug())?->translationKey() ?? $subject->getName() ?? '',
                'choice_translation_domain' => 'messages',
                'label' => 'course.subject',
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
