<?php

namespace App\AI\LessonGeneration;

use Symfony\Component\String\UnicodeString;
use Symfony\Contracts\Translation\TranslatorInterface;

/** @phpstan-import-type GeneratedLessonData from LessonGenerationContract */
final class GeneratedLessonJsonValidator
{
    public function __construct(private readonly TranslatorInterface $translator)
    {
    }

    /** @return array{lesson: GeneratedLessonData} */
    public function validate(string $json): array
    {
        if (strlen($json) > LessonGenerationContract::MAX_JSON_BYTES) {
            $this->reject('$', 'lesson_generation.validation.json_too_large', [
                '%limit%' => LessonGenerationContract::MAX_JSON_BYTES,
            ]);
        }

        try {
            $decoded = json_decode($json, false, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            $failure = '' === trim($json)
                ? GeneratedLessonJsonException::FAILURE_EMPTY
                : GeneratedLessonJsonException::FAILURE_INVALID;

            throw new GeneratedLessonJsonException($failure, $exception->getCode(), $exception);
        }

        $root = $this->objectFields($decoded, ['lesson'], '$');
        $lesson = $this->objectFields(
            $root['lesson'],
            ['title', 'introduction', 'content', 'examples', 'summary'],
            '$.lesson'
        );

        return [
            'lesson' => [
                'title' => $this->requiredSingleLineString(
                    $lesson['title'],
                    '$.lesson.title',
                    LessonGenerationContract::MAX_LESSON_TITLE_LENGTH
                ),
                'introduction' => $this->nullableString(
                    $lesson['introduction'],
                    '$.lesson.introduction',
                    LessonGenerationContract::MAX_LESSON_INTRODUCTION_LENGTH
                ),
                'content' => $this->requiredString(
                    $lesson['content'],
                    '$.lesson.content',
                    LessonGenerationContract::MAX_LESSON_CONTENT_LENGTH
                ),
                'examples' => $this->nullableString(
                    $lesson['examples'],
                    '$.lesson.examples',
                    LessonGenerationContract::MAX_LESSON_EXAMPLES_LENGTH
                ),
                'summary' => $this->requiredString(
                    $lesson['summary'],
                    '$.lesson.summary',
                    LessonGenerationContract::MAX_LESSON_SUMMARY_LENGTH
                ),
            ],
        ];
    }

    /** @param list<string> $expectedKeys
     * @return array<string, mixed>
     */
    private function objectFields(mixed $value, array $expectedKeys, string $path): array
    {
        if (!$value instanceof \stdClass) {
            $this->reject($path, 'lesson_generation.validation.json_object_required');
        }

        $fields = get_object_vars($value);
        $actualKeys = array_keys($fields);
        sort($actualKeys);
        sort($expectedKeys);

        if ($actualKeys !== $expectedKeys) {
            $this->reject($path, 'lesson_generation.validation.json_fields_mismatch');
        }

        return $fields;
    }

    private function requiredString(mixed $value, string $path, int $maxLength): string
    {
        if (!is_string($value) || '' === trim($value)) {
            $this->reject($path, 'lesson_generation.validation.required_text');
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
            $this->reject($path, 'lesson_generation.validation.nullable_text');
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

    private function assertLength(string $value, string $path, int $maxLength): void
    {
        $length = (new UnicodeString($value))->length();
        if ($length > $maxLength) {
            $this->reject($path, 'lesson_generation.validation.text_too_long', [
                '%limit%' => $maxLength,
            ]);
        }
    }

    private function assertSingleLine(string $value, string $path): void
    {
        if (1 === preg_match('/\R/u', $value)) {
            $this->reject($path, 'lesson_generation.validation.single_line');
        }
    }

    /** @param array<string, scalar> $parameters */
    private function reject(string $path, string $reasonKey, array $parameters = []): never
    {
        $reason = $this->translator->trans($reasonKey, $parameters, 'messages');
        $message = $this->translator->trans('lesson_generation.validation.invalid_field', [
            '%path%' => $path,
            '%reason%' => $reason,
        ], 'messages');

        throw new \InvalidArgumentException($message);
    }
}
