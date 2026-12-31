<?php

namespace App\AI\CourseGeneration;

use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

final class GeminiContentGenerator implements StructuredContentGenerator
{
    private const API_BASE_URL = 'https://generativelanguage.googleapis.com/v1beta/models/';
    private const TIMEOUT_SECONDS = 180;
    private const MAX_DURATION_SECONDS = 240;
    private const MAX_RESPONSE_BYTES = 2_565_536;
    private const MAX_OUTPUT_TOKENS = 24_000;

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly string $apiKey,
        private readonly string $model,
    ) {
    }

    /** @param array<string, mixed> $schema */
    public function generate(string $instructions, string $input, array $schema): string
    {
        if ('' === trim($this->apiKey)) {
            throw new CourseGenerationException('La génération IA n’est pas configurée. Renseignez GEMINI_API_KEY dans votre configuration locale.', CourseGenerationException::CATEGORY_CONFIGURATION);
        }

        if ('' === trim($this->model)) {
            throw new CourseGenerationException('La génération IA n’est pas configurée. Renseignez GEMINI_MODEL dans votre configuration locale avec le nom du modèle choisi dans Google AI Studio.', CourseGenerationException::CATEGORY_CONFIGURATION);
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
                        'responseJsonSchema' => $schema,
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
                throw $this->httpError($statusCode);
            }

            return $this->extractText($this->readBoundedBody($response));
        } catch (CourseGenerationException $exception) {
            throw $exception;
        } catch (TransportExceptionInterface $exception) {
            throw new CourseGenerationException('Impossible de joindre le fournisseur IA. Vérifiez votre connexion et réessayez.', CourseGenerationException::CATEGORY_HTTP_TRANSPORT, previous: $exception);
        }
    }

    private function readBoundedBody(ResponseInterface $response): string
    {
        $body = '';
        foreach ($this->httpClient->stream($response, self::TIMEOUT_SECONDS) as $chunk) {
            $body .= $chunk->getContent();
            if (strlen($body) > self::MAX_RESPONSE_BYTES) {
                $response->cancel();

                throw new CourseGenerationException('La réponse du fournisseur IA dépasse la taille maximale autorisée.', CourseGenerationException::CATEGORY_GEMINI_RESPONSE);
            }
        }

        return $body;
    }

    private function extractText(string $body): string
    {
        try {
            $payload = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new CourseGenerationException('Le fournisseur IA a retourné une réponse malformée.', CourseGenerationException::CATEGORY_JSON_DECODING, previous: $exception);
        }

        if (!is_array($payload)) {
            throw new CourseGenerationException('Le fournisseur IA a retourné une réponse malformée.', CourseGenerationException::CATEGORY_JSON_DECODING);
        }

        $candidates = $payload['candidates'] ?? null;
        if (!is_array($candidates) || 1 !== count($candidates) || !is_array($candidates[0] ?? null)) {
            if (is_array($payload['promptFeedback'] ?? null) && isset($payload['promptFeedback']['blockReason'])) {
                throw new CourseGenerationException('Le fournisseur IA a refusé cette demande de génération.', CourseGenerationException::CATEGORY_GEMINI_RESPONSE);
            }

            throw new CourseGenerationException('Le fournisseur IA n’a pas retourné un contenu exploitable.', CourseGenerationException::CATEGORY_GEMINI_RESPONSE);
        }

        $candidate = $candidates[0];
        if ('STOP' !== ($candidate['finishReason'] ?? null)) {
            if (in_array($candidate['finishReason'] ?? null, ['SAFETY', 'RECITATION', 'PROHIBITED_CONTENT', 'BLOCKLIST', 'SPII'], true)) {
                throw new CourseGenerationException('Le fournisseur IA a refusé cette demande de génération.', CourseGenerationException::CATEGORY_GEMINI_RESPONSE);
            }

            throw new CourseGenerationException('Le fournisseur IA a interrompu la génération avant de terminer le contenu.', CourseGenerationException::CATEGORY_GEMINI_RESPONSE);
        }

        $parts = $candidate['content']['parts'] ?? null;
        if (!is_array($parts)) {
            throw new CourseGenerationException('Le fournisseur IA n’a pas retourné un contenu exploitable.', CourseGenerationException::CATEGORY_GEMINI_RESPONSE);
        }

        $texts = [];
        foreach ($parts as $part) {
            if (is_array($part) && is_string($part['text'] ?? null) && '' !== $part['text']) {
                $texts[] = $part['text'];
            }
        }

        if ([] === $texts) {
            throw new CourseGenerationException('Le fournisseur IA n’a pas retourné un contenu exploitable.', CourseGenerationException::CATEGORY_GEMINI_RESPONSE);
        }

        return implode('', $texts);
    }

    private function httpError(int $statusCode): CourseGenerationException
    {
        if (401 === $statusCode || 403 === $statusCode) {
            return new CourseGenerationException('Le fournisseur IA a refusé l’authentification. Vérifiez la configuration côté serveur.', CourseGenerationException::CATEGORY_GEMINI_HTTP, $statusCode);
        }

        if (429 === $statusCode) {
            return new CourseGenerationException('La limite ou le quota du fournisseur IA est atteint. Réessayez plus tard.', CourseGenerationException::CATEGORY_GEMINI_HTTP, $statusCode);
        }

        if ($statusCode >= 500) {
            return new CourseGenerationException('Le fournisseur IA rencontre un problème temporaire. Réessayez plus tard.', CourseGenerationException::CATEGORY_GEMINI_HTTP, $statusCode);
        }

        return new CourseGenerationException('Le fournisseur IA n’a pas accepté la demande de génération.', CourseGenerationException::CATEGORY_GEMINI_HTTP, $statusCode);
    }
}
