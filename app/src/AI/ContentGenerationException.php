<?php

namespace App\AI;

use App\Enum\ContentGenerationErrorCategory;

final class ContentGenerationException extends \RuntimeException
{
    public function __construct(
        string $message,
        public readonly ContentGenerationErrorCategory $category = ContentGenerationErrorCategory::Unexpected,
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
