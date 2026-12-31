<?php

namespace App\AI\CourseGeneration;

final class CourseGenerationException extends \RuntimeException
{
    public const CATEGORY_PARAMETER_VALIDATION = 'parameter_validation';
    public const CATEGORY_CONFIGURATION = 'configuration';
    public const CATEGORY_HTTP_TRANSPORT = 'http_transport';
    public const CATEGORY_GEMINI_HTTP = 'gemini_http';
    public const CATEGORY_JSON_DECODING = 'json_decoding';
    public const CATEGORY_GEMINI_RESPONSE = 'gemini_response';
    public const CATEGORY_UNEXPECTED = 'unexpected';

    public function __construct(
        string $message,
        public readonly string $category = self::CATEGORY_UNEXPECTED,
        public readonly ?int $httpStatus = null,
        public readonly ?string $providerErrorStatus = null,
        public readonly ?int $providerErrorCode = null,
        public readonly ?string $jsonDecodeFailure = null,
        public readonly ?int $jsonErrorCode = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
