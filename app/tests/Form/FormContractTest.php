<?php

namespace App\Tests\Form;

use App\Form\CourseType;
use App\Form\LessonType;
use App\Form\SubjectType;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;

class FormContractTest extends TestCase
{
    public function testSubjectFormKeepsCreatedAtApplicationManaged(): void
    {
        $fields = $this->buildFields(new SubjectType());

        self::assertArrayNotHasKey('createdAt', $fields);
        self::assertFalse($fields['description'][1]['required']);
        self::assertFalse($fields['icon'][1]['required']);
        self::assertArrayNotHasKey('placeholder', $fields['learningDomain'][1]);
    }

    public function testNullableCourseAndLessonFieldsAreOptionalAndPositionsAreIntegers(): void
    {
        $courseFields = $this->buildFields(new CourseType());
        $lessonFields = $this->buildFields(new LessonType());

        self::assertFalse($courseFields['description'][1]['required']);
        self::assertSame(IntegerType::class, $courseFields['position'][0]);
        self::assertFalse($lessonFields['introduction'][1]['required']);
        self::assertFalse($lessonFields['content'][1]['required']);
        self::assertFalse($lessonFields['examples'][1]['required']);
        self::assertFalse($lessonFields['summary'][1]['required']);
        self::assertSame(IntegerType::class, $lessonFields['position'][0]);
    }

    /** @return array<string, array{mixed, array}> */
    private function buildFields(object $type): array
    {
        $fields = [];
        $builder = $this->createStub(FormBuilderInterface::class);
        $builder->method('add')->willReturnCallback(
            static function (string $child, mixed $fieldType = null, array $options = []) use (&$fields, $builder): FormBuilderInterface {
                $fields[$child] = [$fieldType, $options];

                return $builder;
            }
        );

        $type->buildForm($builder, []);

        return $fields;
    }
}
