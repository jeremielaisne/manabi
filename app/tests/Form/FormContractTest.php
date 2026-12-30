<?php

namespace App\Tests\Form;

use App\Form\CourseType;
use App\Form\LessonType;
use App\Form\SubjectType;
use App\Repository\CourseRepository;
use App\Repository\LearningDomainRepository;
use App\Repository\SubjectRepository;
use Doctrine\ORM\QueryBuilder;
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

    public function testEntityChoicesHaveStableLabelAndIdOrdering(): void
    {
        $cases = [
            [new SubjectType(), 'learningDomain', LearningDomainRepository::class, 'domain', 'domain.name'],
            [new CourseType(), 'subject', SubjectRepository::class, 'subject', 'subject.name'],
            [new LessonType(), 'course', CourseRepository::class, 'course', 'course.title'],
        ];

        foreach ($cases as [$type, $fieldName, $repositoryClass, $alias, $sortField]) {
            $fields = $this->buildFields($type);
            $queryBuilder = $this->createMock(QueryBuilder::class);
            $queryBuilder->expects(self::once())->method('orderBy')->with($sortField, 'ASC')->willReturnSelf();
            $queryBuilder->expects(self::once())->method('addOrderBy')->with($alias.'.id', 'ASC')->willReturnSelf();

            $repository = $this->getMockBuilder($repositoryClass)
                ->disableOriginalConstructor()
                ->onlyMethods(['createQueryBuilder'])
                ->getMock();
            $repository->expects(self::once())->method('createQueryBuilder')->with($alias)->willReturn($queryBuilder);

            self::assertIsCallable($fields[$fieldName][1]['query_builder']);
            ($fields[$fieldName][1]['query_builder'])($repository);
        }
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
