<?php

namespace App\AI\CourseGeneration;

use Symfony\Component\String\UnicodeString;

/** @phpstan-import-type GeneratedCourseData from GenerationContract */
final class GeneratedCourseJsonValidator
{
    /** @return GeneratedCourseData */
    public function validate(string $json, GenerationParameters $parameters): array
    {
        if (strlen($json) > GenerationContract::MAX_JSON_BYTES) {
            $this->reject('$', sprintf('dépasse la limite de %d octets.', GenerationContract::MAX_JSON_BYTES));
        }

        try {
            $decoded = json_decode($json, false, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            $failure = '' === trim($json)
                ? GeneratedCourseJsonException::FAILURE_EMPTY
                : GeneratedCourseJsonException::FAILURE_INVALID;

            throw new GeneratedCourseJsonException($failure, $exception->getCode(), $exception);
        }

        $root = $this->objectFields($decoded, ['course', 'lessons'], '$');
        $course = $this->objectFields($root['course'], ['title', 'description'], '$.course');

        $validatedCourse = [
            'title' => $this->requiredSingleLineString($course['title'], '$.course.title', GenerationContract::MAX_COURSE_TITLE_LENGTH),
            'description' => $this->nullableString($course['description'], '$.course.description', GenerationContract::MAX_COURSE_DESCRIPTION_LENGTH),
        ];

        if (!is_array($root['lessons']) || !array_is_list($root['lessons'])) {
            $this->reject('$.lessons', 'doit être un tableau JSON.');
        }

        if (count($root['lessons']) !== $parameters->lessonCount) {
            $this->reject('$.lessons', 'le nombre de leçons ne correspond pas au paramètre demandé.');
        }

        $lessons = [];
        foreach ($root['lessons'] as $lessonIndex => $lessonValue) {
            $path = sprintf('$.lessons[%d]', $lessonIndex);
            $lesson = $this->objectFields(
                $lessonValue,
                ['title', 'introduction', 'content', 'examples', 'summary', 'position', 'exercises'],
                $path
            );

            $expectedPosition = $lessonIndex + 1;
            if ($lesson['position'] !== $expectedPosition) {
                $this->reject($path.'.position', sprintf('doit valoir %d.', $expectedPosition));
            }

            if (!is_array($lesson['exercises']) || !array_is_list($lesson['exercises'])) {
                $this->reject($path.'.exercises', 'doit être un tableau JSON.');
            }

            if (count($lesson['exercises']) !== $parameters->exercisesPerLesson) {
                $this->reject($path.'.exercises', 'le nombre de QCM ne correspond pas au paramètre demandé.');
            }

            $exercises = [];
            foreach ($lesson['exercises'] as $exerciseIndex => $exerciseValue) {
                $exercisePath = sprintf('%s.exercises[%d]', $path, $exerciseIndex);
                $exercise = $this->objectFields(
                    $exerciseValue,
                    ['title', 'type', 'instruction', 'question', 'choices', 'correctAnswer', 'explanation', 'position'],
                    $exercisePath
                );

                $expectedExercisePosition = $exerciseIndex + 1;
                if ($exercise['position'] !== $expectedExercisePosition) {
                    $this->reject($exercisePath.'.position', sprintf('doit valoir %d.', $expectedExercisePosition));
                }

                $type = $this->requiredString($exercise['type'], $exercisePath.'.type', GenerationContract::MAX_EXERCISE_TYPE_LENGTH);
                if (GenerationContract::EXERCISE_TYPE_MULTIPLE_CHOICE !== $type) {
                    $this->reject($exercisePath.'.type', 'doit être multiple_choice.');
                }

                $choices = $this->stringList($exercise['choices'], $exercisePath.'.choices', GenerationContract::MIN_CHOICES, GenerationContract::MAX_CHOICES);
                foreach ($choices as $choiceIndex => $choice) {
                    $this->assertSingleLine($choice, sprintf('%s.choices[%d]', $exercisePath, $choiceIndex));

                    if ($choice !== trim($choice)) {
                        $this->reject(sprintf('%s.choices[%d]', $exercisePath, $choiceIndex), 'ne peut pas avoir d’espace périphérique.');
                    }
                }
                if (count(array_unique($choices, SORT_STRING)) !== count($choices)) {
                    $this->reject($exercisePath.'.choices', 'ne peut pas contenir de doublon.');
                }

                $correctAnswer = $this->stringList($exercise['correctAnswer'], $exercisePath.'.correctAnswer', 1, 1);
                if (!in_array($correctAnswer[0], $choices, true)) {
                    $this->reject($exercisePath.'.correctAnswer[0]', 'doit correspondre exactement à un choix.');
                }

                $exerciseTitle = $this->requiredSingleLineString(
                    $exercise['title'],
                    $exercisePath.'.title',
                    GenerationContract::MAX_EXERCISE_TITLE_LENGTH
                );
                $instruction = $this->nullableSingleLineString(
                    $exercise['instruction'],
                    $exercisePath.'.instruction',
                    GenerationContract::MAX_EXERCISE_INSTRUCTION_LENGTH
                );
                $question = $this->requiredSingleLineString(
                    $exercise['question'],
                    $exercisePath.'.question',
                    GenerationContract::MAX_EXERCISE_QUESTION_LENGTH
                );

                $exercises[] = [
                    'title' => $exerciseTitle,
                    'type' => $type,
                    'instruction' => $instruction,
                    'question' => $question,
                    'choices' => $choices,
                    'correctAnswer' => $correctAnswer,
                    'explanation' => $this->nullableString($exercise['explanation'], $exercisePath.'.explanation', GenerationContract::MAX_EXERCISE_EXPLANATION_LENGTH),
                    'position' => $expectedExercisePosition,
                ];
            }

            $lessons[] = [
                'title' => $this->requiredSingleLineString($lesson['title'], $path.'.title', GenerationContract::MAX_LESSON_TITLE_LENGTH),
                'introduction' => $this->nullableString($lesson['introduction'], $path.'.introduction', GenerationContract::MAX_LESSON_INTRODUCTION_LENGTH),
                'content' => $this->requiredString($lesson['content'], $path.'.content', GenerationContract::MAX_LESSON_CONTENT_LENGTH),
                'examples' => $this->nullableString($lesson['examples'], $path.'.examples', GenerationContract::MAX_LESSON_EXAMPLES_LENGTH),
                'summary' => $this->requiredString($lesson['summary'], $path.'.summary', GenerationContract::MAX_LESSON_SUMMARY_LENGTH),
                'position' => $expectedPosition,
                'exercises' => $exercises,
            ];
        }

        return [
            'course' => $validatedCourse,
            'lessons' => $lessons,
        ];
    }

    /** @param list<string> $expectedKeys
     * @return array<string, mixed>
     */
    private function objectFields(mixed $value, array $expectedKeys, string $path): array
    {
        if (!$value instanceof \stdClass) {
            $this->reject($path, 'doit être un objet JSON.');
        }

        $fields = get_object_vars($value);
        $actualKeys = array_keys($fields);
        sort($actualKeys);
        sort($expectedKeys);

        if ($actualKeys !== $expectedKeys) {
            $this->reject($path, 'contient des champs manquants ou inconnus.');
        }

        return $fields;
    }

    private function requiredString(mixed $value, string $path, int $maxLength): string
    {
        if (!is_string($value) || '' === trim($value)) {
            $this->reject($path, 'doit être une chaîne non vide.');
        }

        $this->assertLength($value, $path, $maxLength);

        return $value;
    }

    private function nullableString(mixed $value, string $path, int $maxLength): ?string
    {
        if (null === $value) {
            return null;
        }

        if (!is_string($value) || '' === trim($value)) {
            $this->reject($path, 'doit être null ou une chaîne non vide.');
        }

        $this->assertLength($value, $path, $maxLength);

        return $value;
    }

    private function requiredSingleLineString(mixed $value, string $path, int $maxLength): string
    {
        $string = $this->requiredString($value, $path, $maxLength);
        $this->assertSingleLine($string, $path);

        return $string;
    }

    private function nullableSingleLineString(mixed $value, string $path, int $maxLength): ?string
    {
        $string = $this->nullableString($value, $path, $maxLength);

        if (null !== $string) {
            $this->assertSingleLine($string, $path);
        }

        return $string;
    }

    /** @return list<string> */
    private function stringList(mixed $value, string $path, int $minItems, int $maxItems): array
    {
        if (!is_array($value) || !array_is_list($value)) {
            $this->reject($path, 'doit être un tableau JSON de chaînes.');
        }

        if (count($value) < $minItems || count($value) > $maxItems) {
            $this->reject($path, sprintf('doit contenir entre %d et %d éléments.', $minItems, $maxItems));
        }

        $strings = [];
        foreach ($value as $index => $item) {
            $strings[] = $this->requiredString($item, sprintf('%s[%d]', $path, $index), GenerationContract::MAX_CHOICE_LENGTH);
        }

        return $strings;
    }

    private function assertLength(string $value, string $path, int $maxLength): void
    {
        if ((new UnicodeString($value))->length() > $maxLength) {
            $this->reject($path, sprintf('dépasse la limite de %d caractères.', $maxLength));
        }
    }

    private function assertSingleLine(string $value, string $path): void
    {
        if (1 === preg_match('/\R/u', $value)) {
            $this->reject($path, 'ne peut pas contenir de retour à la ligne.');
        }
    }

    private function reject(string $path, string $reason): never
    {
        throw new \InvalidArgumentException(sprintf('Réponse de génération invalide à %s : %s', $path, $reason));
    }
}
