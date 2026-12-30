<?php

namespace App\Tests\Form;

use App\Entity\Exercise;
use App\Entity\Lesson;
use App\Form\ExerciseType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\Forms;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Validator\Validation;

class ExerciseTypeTest extends TestCase
{
    public function testTransformsJsonStringsIntoPhpArraysOnSubmission(): void
    {
        [$exercise, $form] = $this->submitForm('["red", "blue"]', '["red"]');

        self::assertTrue($form->isValid());
        self::assertSame(['red', 'blue'], $exercise->getChoices());
        self::assertSame(['red'], $exercise->getCorrectAnswer());
    }

    public function testTransformsPhpArraysIntoJsonStringsForFormView(): void
    {
        $exercise = new Exercise();
        $exercise->setLesson(new Lesson());
        $exercise->setChoices(['red', 'bleu']);
        $exercise->setCorrectAnswer(['accepted' => 'bleu']);

        $form = $this->createForm($exercise);

        self::assertSame("[\n    \"red\",\n    \"bleu\"\n]", $form->get('choices')->getViewData());
        self::assertSame("{\n    \"accepted\": \"bleu\"\n}", $form->get('correctAnswer')->getViewData());
    }

    public function testTransformsJsonObjectsIntoAssociativePhpArrays(): void
    {
        [$exercise, $form] = $this->submitForm(
            '{"first":"red","second":"blue"}',
            '{"accepted":"red"}'
        );

        self::assertTrue($form->isValid());
        self::assertSame(['first' => 'red', 'second' => 'blue'], $exercise->getChoices());
        self::assertSame(['accepted' => 'red'], $exercise->getCorrectAnswer());
    }

    public function testEmptyTextareaValuesBecomeEmptyArraysAndOptionalTextBecomesNull(): void
    {
        [$exercise, $form] = $this->submitForm(" \t\n", '', question: '');

        self::assertTrue($form->isValid());
        self::assertSame([], $exercise->getChoices());
        self::assertSame([], $exercise->getCorrectAnswer());
        self::assertNull($exercise->getInstruction());
        self::assertNull($exercise->getQuestion());
        self::assertNull($exercise->getExplanation());
    }

    public function testInvalidJsonProducesAFieldTransformationError(): void
    {
        [$exercise, $form] = $this->submitForm('{', '["red"]');

        self::assertFalse($form->get('choices')->isSynchronized());
        self::assertFalse($form->isValid());
        self::assertSame([], $exercise->getChoices());
        self::assertSame(
            'Saisissez un tableau JSON ou un objet JSON valide.',
            $form->get('choices')->getErrors()->current()->getMessage()
        );
    }

    public function testInvalidCorrectAnswerJsonProducesAFieldTransformationError(): void
    {
        [$exercise, $form] = $this->submitForm('["red"]', '{');

        self::assertFalse($form->get('correctAnswer')->isSynchronized());
        self::assertFalse($form->isValid());
        self::assertSame([], $exercise->getCorrectAnswer());
    }

    #[DataProvider('unsupportedJsonValues')]
    public function testRejectsUnsupportedTopLevelJsonValues(string $field, string $value): void
    {
        $choices = '[]';
        $correctAnswer = '[]';
        if ('choices' === $field) {
            $choices = $value;
        } else {
            $correctAnswer = $value;
        }

        [, $form] = $this->submitForm($choices, $correctAnswer);

        self::assertFalse($form->get($field)->isSynchronized());
        self::assertFalse($form->isValid());
    }

    public static function unsupportedJsonValues(): iterable
    {
        foreach (['choices', 'correctAnswer'] as $field) {
            foreach ([
                'string' => '"answer"',
                'number' => '42',
                'boolean' => 'true',
                'null' => 'null',
            ] as $kind => $value) {
                yield $field.' rejects '.$kind => [$field, $value];
            }
        }
    }

    public function testInvalidModelDataProducesAFormTransformationError(): void
    {
        $exercise = new Exercise();
        $exercise->setLesson(new Lesson());
        $exercise->setChoices(["invalid-utf8" => "\xB1"]);

        $this->expectException(\Symfony\Component\Form\Exception\TransformationFailedException::class);
        $this->createForm($exercise);
    }

    public function testRequiredTitleAndPositionAreValidatedWithoutTypeErrors(): void
    {
        [$exercise, $form] = $this->submitForm('[]', '[]', title: '   ', position: '');

        self::assertFalse($form->isValid());
        self::assertNull($exercise->getPosition());
        self::assertNotEmpty($form->get('title')->getErrors(true));
        self::assertNotEmpty($form->get('position')->getErrors(true));
    }

    /** @return array{Exercise, FormInterface} */
    private function submitForm(
        string $choices,
        string $correctAnswer,
        string $title = 'Exercise',
        string $position = '1',
        string $question = 'Choose an answer',
    ): array
    {
        $exercise = new Exercise();
        $exercise->setLesson(new Lesson());
        $form = $this->createForm($exercise);
        $form->submit([
            'title' => $title,
            'type' => 'multiple_choice',
            'instruction' => '',
            'question' => $question,
            'choices' => $choices,
            'correctAnswer' => $correctAnswer,
            'explanation' => '',
            'position' => $position,
        ]);

        return [$exercise, $form];
    }

    private function createForm(Exercise $exercise): FormInterface
    {
        $validator = Validation::createValidatorBuilder()
            ->enableAttributeMapping()
            ->getValidator();

        $factory = Forms::createFormFactoryBuilder()
            ->addType(new ExerciseType())
            ->addExtension(new ValidatorExtension($validator))
            ->getFormFactory();

        return $factory->create(ExerciseType::class, $exercise);
    }
}
