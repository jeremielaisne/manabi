<?php

namespace App\Form;

use App\Entity\Exercise;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Exception\TransformationFailedException;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class ExerciseType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('title', null, [
                'label' => 'exercise.title',
            ])
            ->add('type', null, [
                'label' => 'exercise.type',
            ])
            ->add('instruction', null, [
                'label' => 'exercise.instruction',
                'required' => false,
            ])
            ->add('question', null, [
                'label' => 'exercise.question',
                'required' => false,
            ])
            ->add('choices', TextareaType::class, [
                'label' => 'exercise.choices',
                'required' => false,
                'invalid_message' => 'exercise.invalid_json',
            ])
            ->add('correctAnswer', TextareaType::class, [
                'label' => 'exercise.correct_answer',
                'required' => false,
                'invalid_message' => 'exercise.invalid_json',
            ])
            ->add('explanation', null, [
                'label' => 'exercise.explanation',
                'required' => false,
            ])
            ->add('position', IntegerType::class, [
                'label' => 'exercise.position',
            ])
        ;

        $builder->get('choices')->addModelTransformer(
            $this->createJsonArrayTransformer('choices')
        );

        $builder->get('correctAnswer')->addModelTransformer(
            $this->createJsonArrayTransformer('correctAnswer')
        );
    }

    private function createJsonArrayTransformer(string $field): CallbackTransformer
    {
        return new CallbackTransformer(
            function (array $value) use ($field): string {
                try {
                    return json_encode(
                        $value,
                        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
                    );
                } catch (\JsonException $exception) {
                    throw new TransformationFailedException(sprintf('Unable to encode JSON for "%s".', $field), 0, $exception);
                }
            },
            function (?string $value) use ($field): array {
                if (null === $value || '' === trim($value)) {
                    return [];
                }

                try {
                    $decoded = json_decode($value, true, 512, JSON_THROW_ON_ERROR);
                } catch (\JsonException $exception) {
                    throw new TransformationFailedException(sprintf('Invalid JSON provided for "%s".', $field), 0, $exception);
                }

                if (!is_array($decoded)) {
                    throw new TransformationFailedException(sprintf('The value of "%s" must be a JSON array or object.', $field));
                }

                return $decoded;
            }
        );
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Exercise::class,
        ]);
    }
}
