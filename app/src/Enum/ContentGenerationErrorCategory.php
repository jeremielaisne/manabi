<?php

namespace App\Enum;

enum ContentGenerationErrorCategory: string
{
    case ParameterValidation = 'parameter_validation';
    case Configuration = 'configuration';
    case HttpTransport = 'http_transport';
    case GeminiHttp = 'gemini_http';
    case JsonDecoding = 'json_decoding';
    case GeminiResponse = 'gemini_response';
    case DailyLimitReached = 'daily_limit_reached';
    case Unexpected = 'unexpected';
}
