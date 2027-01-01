<?php

namespace App\AI;

use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

final class GeminiContentGenerator
{
    private const API_BASE_URL = 'https://generativelanguage.googleapis.com/v1beta/models/';
    private const TIMEOUT_SECONDS = 180;
    private const MAX_DURATION_SECONDS = 240;
    private const MAX_RESPONSE_BYTES = 2_565_536;
    private const MAX_ERROR_RESPONSE_BYTES = 65_536;
    private const MAX_OUTPUT_TOKENS = 8_000;

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly string $apiKey,
        private readonly string $model,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function generate(string $instructions, string $input): string
    {
        if ('' === trim($this->apiKey)) {
            throw new ContentGenerationException($this->translator->trans('ai.error.api_key_missing', domain: 'messages'), ContentGenerationErrorCategory::Configuration);
        }

        if ('' === trim($this->model)) {
            throw new ContentGenerationException($this->translator->trans('ai.error.model_missing', domain: 'messages'), ContentGenerationErrorCategory::Configuration);
        }

        try {
            $response = $this->httpClient->request('POST', self::API_BASE_URL.rawurlencode(trim($this->model)).':generateContent', [
                'headers' => [
                    'x-goog-api-key' => $this->apiKey,
                    'Content-Type' => 'application/json',
                ],
                'json' => [
                    'systemInstruction' => [
                        'parts' => [['text' => $instructions]],
                    ],
                    'contents' => [[
                        'role' => 'user',
                        'parts' => [['text' => $input]],
                    ]],
                    'generationConfig' => [
                        'responseMimeType' => 'application/json',
                        'candidateCount' => 1,
                        'maxOutputTokens' => self::MAX_OUTPUT_TOKENS,
                    ],
                ],
                'timeout' => self::TIMEOUT_SECONDS,
                'max_duration' => self::MAX_DURATION_SECONDS,
                'buffer' => false,
                'extra' => ['trace_content' => false],
            ]);

            $statusCode = $response->getStatusCode();
            if ($statusCode < 200 || $statusCode >= 300) {
                throw $this->httpError($statusCode, $response);
            }

            return $this->extractText($this->readBoundedBody($response));
        } catch (TransportExceptionInterface $exception) {
            throw new ContentGenerationException($this->translator->trans('ai.error.transport', domain: 'messages'), ContentGenerationErrorCategory::HttpTransport, previous: $exception);
        }
    }

    private function readBoundedBody(ResponseInterface $response): string
    {
        $body = '';
        foreach ($this->httpClient->stream($response, self::TIMEOUT_SECONDS) as $chunk) {
            $body .= $chunk->getContent();
            if (strlen($body) > self::MAX_RESPONSE_BYTES) {
                $response->cancel();

                throw new ContentGenerationException($this->translator->trans('ai.error.response_too_large', domain: 'messages'), ContentGenerationErrorCategory::GeminiResponse);
            }
        }

        return $body;
    }

    private function extractText(string $body): string
    {
        try {
            $payload = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new ContentGenerationException($this->translator->trans('ai.error.malformed_response', domain: 'messages'), ContentGenerationErrorCategory::JsonDecoding, previous: $exception);
        }

        if (!is_array($payload)) {
            throw new ContentGenerationException($this->translator->trans('ai.error.malformed_response', domain: 'messages'), ContentGenerationErrorCategory::JsonDecoding);
        }

        $candidates = $payload['candidates'] ?? null;
        if (!is_array($candidates) || 1 !== count($candidates) || !is_array($candidates[0] ?? null)) {
            if (is_array($payload['promptFeedback'] ?? null) && isset($payload['promptFeedback']['blockReason'])) {
                throw new ContentGenerationException($this->translator->trans('ai.error.request_refused', domain: 'messages'), ContentGenerationErrorCategory::GeminiResponse);
            }

            throw new ContentGenerationException($this->translator->trans('ai.error.unusable_response', domain: 'messages'), ContentGenerationErrorCategory::GeminiResponse);
        }

        $candidate = $candidates[0];
        if ('STOP' !== ($candidate['finishReason'] ?? null)) {
            if (in_array($candidate['finishReason'] ?? null, ['SAFETY', 'RECITATION', 'PROHIBITED_CONTENT', 'BLOCKLIST', 'SPII'], true)) {
                throw new ContentGenerationException($this->translator->trans('ai.error.request_refused', domain: 'messages'), ContentGenerationErrorCategory::GeminiResponse);
            }

            throw new ContentGenerationException($this->translator->trans('ai.error.generation_interrupted', domain: 'messages'), ContentGenerationErrorCategory::GeminiResponse);
        }

        $parts = $candidate['content']['parts'] ?? null;
        if (!is_array($parts)) {
            throw new ContentGenerationException($this->translator->trans('ai.error.unusable_response', domain: 'messages'), ContentGenerationErrorCategory::GeminiResponse);
        }

        $texts = [];
        foreach ($parts as $part) {
            if (is_array($part) && is_string($part['text'] ?? null) && '' !== $part['text']) {
                $texts[] = $part['text'];
            }
        }

        if ([] === $texts) {
            throw new ContentGenerationException($this->translator->trans('ai.error.unusable_response', domain: 'messages'), ContentGenerationErrorCategory::GeminiResponse);
        }

        return implode('', $texts);
    }

    private function httpError(int $statusCode, ResponseInterface $response): ContentGenerationException
    {
        [$providerErrorStatus, $providerErrorCode] = $this->providerErrorDetails($response);

        if (401 === $statusCode || 403 === $statusCode) {
            $messageKey = 'ai.error.authentication';
        } elseif (429 === $statusCode) {
            $messageKey = 'ai.error.quota';
        } elseif ($statusCode >= 500) {
            $messageKey = 'ai.error.temporary';
        } else {
            $messageKey = 'ai.error.request_rejected';
        }

        return new ContentGenerationException(
            $this->translator->trans($messageKey, domain: 'messages'),
            ContentGenerationErrorCategory::GeminiHttp,
            $statusCode,
            $providerErrorStatus,
            $providerErrorCode
        );
    }

    /** @return array{?string, ?int} */
    private function providerErrorDetails(ResponseInterface $response): array
    {
        $body = '';
        try {
            foreach ($this->httpClient->stream($response, self::TIMEOUT_SECONDS) as $chunk) {
                $chunkContent = $chunk->getContent();
                if (strlen($body) + strlen($chunkContent) > self::MAX_ERROR_RESPONSE_BYTES) {
                    $response->cancel();

                    return [null, null];
                }

                $body .= $chunkContent;
            }

            $payload = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            return [null, null];
        }

        $error = is_array($payload) ? ($payload['error'] ?? null) : null;
        if (!is_array($error)) {
            return [null, null];
        }

        $status = $error['status'] ?? null;
        $providerErrorStatus = is_string($status) && 1 === preg_match('/\A[A-Z][A-Z0-9_]{0,63}\z/', $status)
            ? $status
            : null;
        $code = $error['code'] ?? null;
        $providerErrorCode = is_int($code) && 100 <= $code && 599 >= $code ? $code : null;

        return [$providerErrorStatus, $providerErrorCode];
    }
}
