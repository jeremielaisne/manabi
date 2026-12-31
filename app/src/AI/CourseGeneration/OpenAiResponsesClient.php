<?php

namespace App\AI\CourseGeneration;

use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

final class OpenAiResponsesClient
{
    private const API_URL = 'https://api.openai.com/v1/responses';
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
            throw new CourseGenerationException('La génération IA n’est pas configurée. Renseignez OPENAI_API_KEY dans votre configuration locale.');
        }

        if ('' === trim($this->model)) {
            throw new CourseGenerationException('La génération IA n’est pas configurée. Renseignez OPENAI_MODEL dans votre configuration locale.');
        }

        try {
            $response = $this->httpClient->request('POST', self::API_URL, [
                'headers' => [
                    'Authorization' => 'Bearer '.$this->apiKey,
                    'Content-Type' => 'application/json',
                ],
                'json' => [
                    'model' => $this->model,
                    'store' => false,
                    'instructions' => $instructions,
                    'input' => $input,
                    'max_output_tokens' => self::MAX_OUTPUT_TOKENS,
                    'text' => [
                        'format' => [
                            'type' => 'json_schema',
                            'name' => 'manabi_generated_course',
                            'strict' => true,
                            'schema' => $schema,
                        ],
                    ],
                ],
                'timeout' => self::TIMEOUT_SECONDS,
                'max_duration' => self::MAX_DURATION_SECONDS,
                'buffer' => false,
            ]);

            $statusCode = $response->getStatusCode();
            if ($statusCode < 200 || $statusCode >= 300) {
                throw $this->httpError($statusCode);
            }

            return $this->extractText($this->readBoundedBody($response));
        } catch (CourseGenerationException $exception) {
            throw $exception;
        } catch (TransportExceptionInterface $exception) {
            throw new CourseGenerationException('Impossible de joindre le fournisseur IA. Vérifiez votre connexion et réessayez.', previous: $exception);
        }
    }

    private function readBoundedBody(ResponseInterface $response): string
    {
        $body = '';
        foreach ($this->httpClient->stream($response, self::TIMEOUT_SECONDS) as $chunk) {
            $body .= $chunk->getContent();
            if (strlen($body) > self::MAX_RESPONSE_BYTES) {
                $response->cancel();

                throw new CourseGenerationException('La réponse du fournisseur IA dépasse la taille maximale autorisée.');
            }
        }

        return $body;
    }

    private function extractText(string $body): string
    {
        try {
            $payload = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new CourseGenerationException('Le fournisseur IA a retourné une réponse malformée.', previous: $exception);
        }

        if (!is_array($payload) || 'completed' !== ($payload['status'] ?? null) || !is_array($payload['output'] ?? null)) {
            throw new CourseGenerationException('Le fournisseur IA n’a pas terminé la génération correctement.');
        }

        $texts = [];
        foreach ($payload['output'] as $item) {
            if (!is_array($item) || 'message' !== ($item['type'] ?? null) || !is_array($item['content'] ?? null)) {
                continue;
            }

            foreach ($item['content'] as $content) {
                if (!is_array($content)) {
                    continue;
                }

                if ('refusal' === ($content['type'] ?? null)) {
                    throw new CourseGenerationException('Le fournisseur IA a refusé cette demande de génération.');
                }

                if ('output_text' === ($content['type'] ?? null) && is_string($content['text'] ?? null)) {
                    $texts[] = $content['text'];
                }
            }
        }

        if (1 !== count($texts)) {
            throw new CourseGenerationException('Le fournisseur IA n’a pas retourné un contenu exploitable.');
        }

        return $texts[0];
    }

    private function httpError(int $statusCode): CourseGenerationException
    {
        if (401 === $statusCode || 403 === $statusCode) {
            return new CourseGenerationException('Le fournisseur IA a refusé l’authentification. Vérifiez la configuration côté serveur.');
        }

        if (429 === $statusCode) {
            return new CourseGenerationException('La limite ou le quota du fournisseur IA est atteint. Réessayez plus tard.');
        }

        if ($statusCode >= 500) {
            return new CourseGenerationException('Le fournisseur IA rencontre un problème temporaire. Réessayez plus tard.');
        }

        return new CourseGenerationException('Le fournisseur IA n’a pas accepté la demande de génération.');
    }
}
