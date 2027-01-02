<?php

namespace App\AI\LessonGeneration;

use App\AI\ContentGenerationException;
use App\AI\GeminiContentGenerator;
use App\Enum\ContentGenerationErrorCategory;
use App\Enum\SubjectUrlSlug;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/** @phpstan-import-type GeneratedLessonData from LessonGenerationContract */
final class LessonGenerationService
{
    public function __construct(
        private readonly GeminiContentGenerator $contentGenerator,
        private readonly GeneratedLessonJsonValidator $jsonValidator,
        private readonly ValidatorInterface $validator,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /** @return array{lesson: GeneratedLessonData} */
    public function generate(LessonGenerationParameters $parameters): array
    {
        if (count($this->validator->validate($parameters)) > 0) {
            throw new ContentGenerationException($this->translator->trans('lesson_generation.validation.invalid_parameters', domain: 'messages'), ContentGenerationErrorCategory::ParameterValidation);
        }

        $subject = $parameters->subject;
        $theme = $parameters->theme;
        $level = $parameters->level;

        if (null === $subject || null === $theme || null === $level) {
            throw new ContentGenerationException($this->translator->trans('lesson_generation.validation.incomplete_parameters', domain: 'messages'), ContentGenerationErrorCategory::ParameterValidation);
        }

        $instructions = $this->instructions($parameters);
        try {
            $input = json_encode([
                'subject' => $subject->getName(),
                'theme' => $theme,
                'level' => $level->value,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        } catch (\JsonException $exception) {
            throw new ContentGenerationException($this->translator->trans('lesson_generation.validation.parameters_not_encodable', domain: 'messages'), ContentGenerationErrorCategory::ParameterValidation, previous: $exception);
        }

        try {
            $json = $this->contentGenerator->generate($instructions, $input);

            return $this->jsonValidator->validate($json);
        } catch (\InvalidArgumentException $exception) {
            $jsonDecodeFailure = $exception instanceof GeneratedLessonJsonException ? $exception->failure : null;
            $jsonErrorCode = $exception instanceof GeneratedLessonJsonException ? $exception->jsonErrorCode : null;
            $category = null !== $jsonDecodeFailure || $exception->getPrevious() instanceof \JsonException
                ? ContentGenerationErrorCategory::JsonDecoding
                : ContentGenerationErrorCategory::GeminiResponse;

            throw new ContentGenerationException($this->translator->trans('lesson_generation.validation.provider_contract', domain: 'messages'), $category, jsonDecodeFailure: $jsonDecodeFailure, jsonErrorCode: $jsonErrorCode, previous: $exception);
        }
    }

    private function instructions(LessonGenerationParameters $parameters): string
    {
        $subjectName = $parameters->subject?->getName() ?? '';
        $isEnglish = SubjectUrlSlug::English === SubjectUrlSlug::fromDatabaseSlug($parameters->subject?->getSlug())
            || in_array(strtolower(trim($subjectName)), ['anglais', 'english'], true);
        $contentLanguage = $isEnglish ? 'english' : 'french';

        return $this->translator->trans('ai.lesson_generation.system_instruction', [
            '%title_limit%' => LessonGenerationContract::MAX_LESSON_TITLE_LENGTH,
            '%introduction_limit%' => LessonGenerationContract::MAX_LESSON_INTRODUCTION_LENGTH,
            '%content_limit%' => LessonGenerationContract::MAX_LESSON_CONTENT_LENGTH,
            '%examples_limit%' => LessonGenerationContract::MAX_LESSON_EXAMPLES_LENGTH,
            '%summary_limit%' => LessonGenerationContract::MAX_LESSON_SUMMARY_LENGTH,
            '%subject%' => $subjectName,
            '%level%' => $this->translator->trans('lesson_generation.level.'.$parameters->level?->value, domain: 'messages'),
            '%output_language%' => $this->translator->trans('ai.output_language.'.$contentLanguage, domain: 'messages'),
        ], 'messages');
    }
}
