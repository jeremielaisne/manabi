<?php

namespace App\AI;

use App\Enum\ContentGenerationErrorCategory;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

final class GeminiContentGenerator
{
    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly string $apiKey,
        private readonly string $model,
        private readonly TranslatorInterface $translator,
        private readonly string $apiBaseUrl,
        private readonly int $timeout,
        private readonly int $maxDuration,
        private readonly int $maxResponseBytes,
        private readonly int $maxErrorResponseBytes,
        private readonly int $maxOutputTokens,
        private readonly GeminiUsageTracker $usageTracker,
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

        $this->usageTracker->recordCallOrFail();

        try {
            $response = $this->httpClient->request('POST', $this->apiBaseUrl.rawurlencode(trim($this->model)).':generateContent', [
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
                        'maxOutputTokens' => $this->maxOutputTokens,
                    ],
                ],
                'timeout' => $this->timeout,
                'max_duration' => $this->maxDuration,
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
        foreach ($this->httpClient->stream($response, $this->timeout) as $chunk) {
            $body .= $chunk->getContent();
            if (strlen($body) > $this->maxResponseBytes) {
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
            foreach ($this->httpClient->stream($response, $this->timeout) as $chunk) {
                $chunkContent = $chunk->getContent();
                if (strlen($body) + strlen($chunkContent) > $this->maxErrorResponseBytes) {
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
