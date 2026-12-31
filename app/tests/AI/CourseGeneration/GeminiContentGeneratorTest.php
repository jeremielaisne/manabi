<?php

namespace App\Tests\AI\CourseGeneration;

use App\AI\CourseGeneration\CourseGenerationException;
use App\AI\CourseGeneration\GeminiContentGenerator;
use App\AI\CourseGeneration\GenerationContract;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class GeminiContentGeneratorTest extends TestCase
{
    public function testBuildsGeminiGenerateContentRequestWithStructuredJsonOutput(): void
    {
        $request = null;
        $generatedJson = '{"course":{},"lessons":[]}';
        $httpClient = new MockHttpClient(static function (string $method, string $url, array $options) use (&$request, $generatedJson): MockResponse {
            $request = [$method, $url, $options];

            return new MockResponse(self::responseBody($generatedJson));
        });

        $result = $this->apiClient($httpClient)->generate('Strict course rules', '{"subject":"Anglais","theme":"Past tense"}', $this->schema());

        self::assertSame($generatedJson, $result);
        self::assertIsArray($request);
        self::assertSame('POST', $request[0]);
        self::assertSame('https://generativelanguage.googleapis.com/v1beta/models/test-model:generateContent', $request[1]);
        self::assertContains('x-goog-api-key: test-api-key', $request[2]['headers']);
        self::assertSame(180.0, $request[2]['timeout']);
        self::assertSame(240.0, $request[2]['max_duration']);
        self::assertFalse($request[2]['buffer']);
        self::assertSame(['trace_content' => false], $request[2]['extra']);

        $payload = json_decode($request[2]['body'], true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('Strict course rules', $payload['systemInstruction']['parts'][0]['text']);
        self::assertSame('{"subject":"Anglais","theme":"Past tense"}', $payload['contents'][0]['parts'][0]['text']);
        self::assertSame('application/json', $payload['generationConfig']['responseMimeType']);
        self::assertArrayNotHasKey('responseJsonSchema', $payload['generationConfig']);
        self::assertSame(1, $payload['generationConfig']['candidateCount']);
        self::assertSame(8_000, $payload['generationConfig']['maxOutputTokens']);
    }

    public function testMissingApiKeyFailsBeforeMakingAnHttpRequest(): void
    {
        $httpClient = new MockHttpClient(new MockResponse(self::responseBody('{}')));

        try {
            (new GeminiContentGenerator($httpClient, '', 'test-model'))->generate('rules', 'input', $this->schema());
            self::fail('Expected missing API key to be rejected.');
        } catch (CourseGenerationException $exception) {
            self::assertStringContainsString('GEMINI_API_KEY', $exception->getMessage());
        }

        self::assertSame(0, $httpClient->getRequestsCount());
    }

    public function testMissingModelFailsBeforeMakingAnHttpRequest(): void
    {
        $httpClient = new MockHttpClient(new MockResponse(self::responseBody('{}')));

        try {
            (new GeminiContentGenerator($httpClient, 'test-api-key', ''))->generate('rules', 'input', $this->schema());
            self::fail('Expected missing model to be rejected.');
        } catch (CourseGenerationException $exception) {
            self::assertStringContainsString('GEMINI_MODEL', $exception->getMessage());
        }

        self::assertSame(0, $httpClient->getRequestsCount());
    }

    #[DataProvider('httpErrors')]
    public function testHttpErrorsAreMappedWithoutExposingProviderResponseBody(int $statusCode, string $expectedMessage): void
    {
        $httpClient = new MockHttpClient(new MockResponse('secret provider diagnostics', ['http_code' => $statusCode]));

        try {
            $this->apiClient($httpClient)->generate('rules', 'input', $this->schema());
            self::fail('Expected HTTP error to be reported.');
        } catch (CourseGenerationException $exception) {
            self::assertStringContainsString($expectedMessage, $exception->getMessage());
            self::assertStringNotContainsString('secret provider diagnostics', $exception->getMessage());
            self::assertSame(CourseGenerationException::CATEGORY_GEMINI_HTTP, $exception->category);
            self::assertSame($statusCode, $exception->httpStatus);
            self::assertNull($exception->providerErrorStatus);
            self::assertNull($exception->providerErrorCode);
        }

        self::assertSame(1, $httpClient->getRequestsCount());
    }

    public function testHttpErrorCarriesOnlyStructuredGoogleErrorFields(): void
    {
        $body = json_encode([
            'error' => [
                'code' => 400,
                'status' => 'INVALID_ARGUMENT',
                'message' => 'PRIVATE_PROVIDER_MESSAGE_MARKER',
            ],
        ], JSON_THROW_ON_ERROR);
        $httpClient = new MockHttpClient(new MockResponse($body, ['http_code' => 400]));

        try {
            $this->apiClient($httpClient)->generate('rules', 'input', $this->schema());
            self::fail('Expected HTTP error to be reported.');
        } catch (CourseGenerationException $exception) {
            self::assertSame(400, $exception->httpStatus);
            self::assertSame('INVALID_ARGUMENT', $exception->providerErrorStatus);
            self::assertSame(400, $exception->providerErrorCode);
            self::assertStringNotContainsString('PRIVATE_PROVIDER_MESSAGE_MARKER', $exception->getMessage());
        }
    }

    public function testUnrecognizedStructuredGoogleErrorFieldsAreIgnored(): void
    {
        $body = json_encode([
            'error' => [
                'code' => '400',
                'status' => 'PRIVATE provider detail',
                'message' => 'PRIVATE_PROVIDER_MESSAGE_MARKER',
            ],
        ], JSON_THROW_ON_ERROR);
        $httpClient = new MockHttpClient(new MockResponse($body, ['http_code' => 400]));

        try {
            $this->apiClient($httpClient)->generate('rules', 'input', $this->schema());
            self::fail('Expected HTTP error to be reported.');
        } catch (CourseGenerationException $exception) {
            self::assertSame(400, $exception->httpStatus);
            self::assertNull($exception->providerErrorStatus);
            self::assertNull($exception->providerErrorCode);
            self::assertStringNotContainsString('PRIVATE_PROVIDER_MESSAGE_MARKER', $exception->getMessage());
        }
    }

    public static function httpErrors(): iterable
    {
        yield 'authentication rejected' => [401, 'authentification'];
        yield 'permission rejected' => [403, 'authentification'];
        yield 'quota or rate limit' => [429, 'quota'];
        yield 'provider unavailable' => [503, 'problème temporaire'];
    }

    public function testTimeoutAndNetworkErrorsAreMappedWithoutExposingTransportDetails(): void
    {
        $httpClient = new MockHttpClient(static function (): never {
            throw new TransportException('private timeout diagnostic');
        });

        try {
            $this->apiClient($httpClient)->generate('rules', 'input', $this->schema());
            self::fail('Expected transport error to be reported.');
        } catch (CourseGenerationException $exception) {
            self::assertStringContainsString('Impossible de joindre', $exception->getMessage());
            self::assertStringNotContainsString('private timeout diagnostic', $exception->getMessage());
            self::assertSame(CourseGenerationException::CATEGORY_HTTP_TRANSPORT, $exception->category);
            self::assertInstanceOf(TransportException::class, $exception->getPrevious());
        }
    }

    public function testMalformedProviderEnvelopeIsRejected(): void
    {
        $httpClient = new MockHttpClient(new MockResponse('{invalid'));

        try {
            $this->apiClient($httpClient)->generate('rules', 'input', $this->schema());
            self::fail('Expected malformed provider envelope to be rejected.');
        } catch (CourseGenerationException $exception) {
            self::assertStringContainsString('réponse malformée', $exception->getMessage());
            self::assertSame(CourseGenerationException::CATEGORY_JSON_DECODING, $exception->category);
            self::assertInstanceOf(\JsonException::class, $exception->getPrevious());
        }
    }

    public function testMissingTextAndIncompleteCandidatesAreRejected(): void
    {
        $responses = [
            ['candidates' => []],
            ['candidates' => [['finishReason' => 'MAX_TOKENS', 'content' => ['parts' => [['text' => '{}']]]]]],
            ['candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [['inlineData' => []]]]]]],
        ];

        foreach ($responses as $response) {
            try {
                $client = new MockHttpClient(new MockResponse(json_encode($response, JSON_THROW_ON_ERROR)));
                $this->apiClient($client)->generate('rules', 'input', $this->schema());
                self::fail('Expected incomplete response to be rejected.');
            } catch (CourseGenerationException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testModelRefusalIsReportedWithoutProviderDetails(): void
    {
        $response = ['candidates' => [['finishReason' => 'SAFETY', 'content' => ['parts' => []]]]];
        $client = new MockHttpClient(new MockResponse(json_encode($response, JSON_THROW_ON_ERROR)));

        $this->expectException(CourseGenerationException::class);
        $this->expectExceptionMessage('refusé');

        $this->apiClient($client)->generate('rules', 'input', $this->schema());
    }

    public function testProviderResponseSizeIsBounded(): void
    {
        $httpClient = new MockHttpClient(new MockResponse(str_repeat('x', 2_565_537)));

        $this->expectException(CourseGenerationException::class);
        $this->expectExceptionMessage('taille maximale');

        $this->apiClient($httpClient)->generate('rules', 'input', $this->schema());
    }

    /** @return array<string, mixed> */
    private function schema(): array
    {
        return GenerationContract::structuredOutputSchema(3, 3);
    }

    private function apiClient(MockHttpClient $httpClient): GeminiContentGenerator
    {
        return new GeminiContentGenerator($httpClient, 'test-api-key', 'test-model');
    }

    private static function responseBody(string $generatedJson): string
    {
        return json_encode([
            'candidates' => [[
                'finishReason' => 'STOP',
                'content' => [
                    'role' => 'model',
                    'parts' => [['text' => $generatedJson]],
                ],
            ]],
        ], JSON_THROW_ON_ERROR);
    }
}
