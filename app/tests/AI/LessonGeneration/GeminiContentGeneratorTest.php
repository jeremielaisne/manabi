<?php

namespace App\Tests\AI\LessonGeneration;

use App\AI\ContentGenerationException;
use App\AI\GeminiContentGenerator;
use App\AI\GeminiUsageTracker;
use App\Enum\ContentGenerationErrorCategory;
use App\Repository\GeminiDailyUsageRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Translation\Loader\YamlFileLoader;
use Symfony\Component\Translation\Translator;

final class GeminiContentGeneratorTest extends TestCase
{
    private const TEST_API_BASE_URL = 'https://generativelanguage.googleapis.com/v1beta/models/';
    private const TEST_TIMEOUT = 180;
    private const TEST_MAX_DURATION = 240;
    private const TEST_MAX_RESPONSE_BYTES = 2_565_536;
    private const TEST_MAX_ERROR_RESPONSE_BYTES = 65_536;
    private const TEST_MAX_OUTPUT_TOKENS = 8_000;

    public function testBuildsGeminiGenerateContentRequestWithStructuredJsonOutput(): void
    {
        $request = null;
        $generatedJson = '{"lesson":{}}';
        $httpClient = new MockHttpClient(static function (string $method, string $url, array $options) use (&$request, $generatedJson): MockResponse {
            $request = [$method, $url, $options];

            return new MockResponse(self::responseBody($generatedJson));
        });

        $result = $this->apiClient($httpClient)->generate('Strict lesson rules', '{"subject":"Anglais","theme":"Past tense","level":"beginner"}');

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
        self::assertSame('Strict lesson rules', $payload['systemInstruction']['parts'][0]['text']);
        self::assertSame('{"subject":"Anglais","theme":"Past tense","level":"beginner"}', $payload['contents'][0]['parts'][0]['text']);
        self::assertSame('application/json', $payload['generationConfig']['responseMimeType']);
        self::assertArrayNotHasKey('responseJsonSchema', $payload['generationConfig']);
        self::assertSame(1, $payload['generationConfig']['candidateCount']);
        self::assertSame(8_000, $payload['generationConfig']['maxOutputTokens']);
    }

    public function testUsesInjectedGeminiApiAndRequestSettings(): void
    {
        $request = null;
        $httpClient = new MockHttpClient(static function (string $method, string $url, array $options) use (&$request): MockResponse {
            $request = [$url, $options];

            return new MockResponse(self::responseBody('{}'));
        });

        $this->apiClient(
            $httpClient,
            apiBaseUrl: 'https://gemini.example.test/models/',
            timeout: 31,
            maxDuration: 47,
            maxOutputTokens: 4321
        )->generate('rules', 'input');

        self::assertIsArray($request);
        self::assertSame('https://gemini.example.test/models/test-model:generateContent', $request[0]);
        self::assertSame(31.0, $request[1]['timeout']);
        self::assertSame(47.0, $request[1]['max_duration']);
        $payload = json_decode($request[1]['body'], true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(4321, $payload['generationConfig']['maxOutputTokens']);
    }

    public function testMissingApiKeyFailsBeforeMakingAnHttpRequest(): void
    {
        $httpClient = new MockHttpClient(new MockResponse(self::responseBody('{}')));

        try {
            $this->apiClient($httpClient, apiKey: '')->generate('rules', 'input');
            self::fail('Expected missing API key to be rejected.');
        } catch (ContentGenerationException $exception) {
            self::assertStringContainsString('GEMINI_API_KEY', $exception->getMessage());
        }

        self::assertSame(0, $httpClient->getRequestsCount());
    }

    public function testDailyLimitRefusalDoesNotMakeAnHttpRequest(): void
    {
        $translator = self::translator('en');
        $usageRepository = $this->createMock(GeminiDailyUsageRepository::class);
        $usageRepository->expects(self::once())
            ->method('incrementIfBelowLimit')
            ->willReturn(false);
        $usageTracker = new GeminiUsageTracker($usageRepository, new MockClock('2027-01-01'), $translator, 20);
        $httpClient = new MockHttpClient(new MockResponse(self::responseBody('{}')));

        try {
            $this->apiClient($httpClient, translator: $translator, usageTracker: $usageTracker)->generate('rules', 'input');
            self::fail('The daily limit should reject the call.');
        } catch (ContentGenerationException $exception) {
            self::assertSame(ContentGenerationErrorCategory::DailyLimitReached, $exception->category);
            self::assertSame('The daily limit of 20 Gemini calls has been reached. Try again tomorrow.', $exception->getMessage());
        }

        self::assertSame(0, $httpClient->getRequestsCount());
    }

    public function testConfigurationErrorsUseTheActiveTranslation(): void
    {
        $httpClient = new MockHttpClient(new MockResponse(self::responseBody('{}')));

        try {
            $this->apiClient($httpClient, apiKey: '', translator: self::translator('en'))->generate('rules', 'input');
            self::fail('Expected missing API key to be rejected.');
        } catch (ContentGenerationException $exception) {
            self::assertSame(
                'AI generation is not configured. Set GEMINI_API_KEY in your local configuration.',
                $exception->getMessage()
            );
        }

        self::assertSame(0, $httpClient->getRequestsCount());
    }

    public function testMissingModelFailsBeforeMakingAnHttpRequest(): void
    {
        $httpClient = new MockHttpClient(new MockResponse(self::responseBody('{}')));

        try {
            $this->apiClient($httpClient, model: '')->generate('rules', 'input');
            self::fail('Expected missing model to be rejected.');
        } catch (ContentGenerationException $exception) {
            self::assertStringContainsString('GEMINI_MODEL', $exception->getMessage());
        }

        self::assertSame(0, $httpClient->getRequestsCount());
    }

    #[DataProvider('httpErrors')]
    public function testHttpErrorsAreMappedWithoutExposingProviderResponseBody(int $statusCode, string $expectedMessage): void
    {
        $httpClient = new MockHttpClient(new MockResponse('secret provider diagnostics', ['http_code' => $statusCode]));

        try {
            $this->apiClient($httpClient)->generate('rules', 'input');
            self::fail('Expected HTTP error to be reported.');
        } catch (ContentGenerationException $exception) {
            self::assertStringContainsString($expectedMessage, $exception->getMessage());
            self::assertStringNotContainsString('secret provider diagnostics', $exception->getMessage());
            self::assertSame(ContentGenerationErrorCategory::GeminiHttp, $exception->category);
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
            $this->apiClient($httpClient)->generate('rules', 'input');
            self::fail('Expected HTTP error to be reported.');
        } catch (ContentGenerationException $exception) {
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
            $this->apiClient($httpClient)->generate('rules', 'input');
            self::fail('Expected HTTP error to be reported.');
        } catch (ContentGenerationException $exception) {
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
            $this->apiClient($httpClient)->generate('rules', 'input');
            self::fail('Expected transport error to be reported.');
        } catch (ContentGenerationException $exception) {
            self::assertStringContainsString('Impossible de joindre', $exception->getMessage());
            self::assertStringNotContainsString('private timeout diagnostic', $exception->getMessage());
            self::assertSame(ContentGenerationErrorCategory::HttpTransport, $exception->category);
            self::assertInstanceOf(TransportException::class, $exception->getPrevious());
        }
    }

    public function testMalformedProviderEnvelopeIsRejected(): void
    {
        $httpClient = new MockHttpClient(new MockResponse('{invalid'));

        try {
            $this->apiClient($httpClient)->generate('rules', 'input');
            self::fail('Expected malformed provider envelope to be rejected.');
        } catch (ContentGenerationException $exception) {
            self::assertStringContainsString('réponse malformée', $exception->getMessage());
            self::assertSame(ContentGenerationErrorCategory::JsonDecoding, $exception->category);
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
                $this->apiClient($client)->generate('rules', 'input');
                self::fail('Expected incomplete response to be rejected.');
            } catch (ContentGenerationException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testModelRefusalIsReportedWithoutProviderDetails(): void
    {
        $response = ['candidates' => [['finishReason' => 'SAFETY', 'content' => ['parts' => []]]]];
        $client = new MockHttpClient(new MockResponse(json_encode($response, JSON_THROW_ON_ERROR)));

        $this->expectException(ContentGenerationException::class);
        $this->expectExceptionMessage('refusé');

        $this->apiClient($client)->generate('rules', 'input');
    }

    public function testProviderResponseSizeIsBounded(): void
    {
        $httpClient = new MockHttpClient(new MockResponse(str_repeat('x', 2_565_537)));

        $this->expectException(ContentGenerationException::class);
        $this->expectExceptionMessage('taille maximale');

        $this->apiClient($httpClient)->generate('rules', 'input');
    }

    public function testConfiguredSuccessAndErrorResponseLimitsAreApplied(): void
    {
        $oversizedSuccess = new MockHttpClient(new MockResponse('too large'));
        try {
            $this->apiClient($oversizedSuccess, maxResponseBytes: 1)->generate('rules', 'input');
            self::fail('Expected the configured success response limit to be enforced.');
        } catch (ContentGenerationException $exception) {
            self::assertSame(ContentGenerationErrorCategory::GeminiResponse, $exception->category);
        }

        $providerError = json_encode([
            'error' => [
                'code' => 400,
                'status' => 'INVALID_ARGUMENT',
                'message' => str_repeat('x', 100),
            ],
        ], JSON_THROW_ON_ERROR);
        $oversizedError = new MockHttpClient(new MockResponse($providerError, ['http_code' => 400]));

        try {
            $this->apiClient($oversizedError, maxErrorResponseBytes: 1)->generate('rules', 'input');
            self::fail('Expected the configured error response limit to be enforced.');
        } catch (ContentGenerationException $exception) {
            self::assertSame(400, $exception->httpStatus);
            self::assertNull($exception->providerErrorStatus);
            self::assertNull($exception->providerErrorCode);
            self::assertStringNotContainsString('INVALID_ARGUMENT', $exception->getMessage());
        }
    }

    private function apiClient(
        MockHttpClient $httpClient,
        string $apiKey = 'test-api-key',
        string $model = 'test-model',
        ?Translator $translator = null,
        string $apiBaseUrl = self::TEST_API_BASE_URL,
        int $timeout = self::TEST_TIMEOUT,
        int $maxDuration = self::TEST_MAX_DURATION,
        int $maxResponseBytes = self::TEST_MAX_RESPONSE_BYTES,
        int $maxErrorResponseBytes = self::TEST_MAX_ERROR_RESPONSE_BYTES,
        int $maxOutputTokens = self::TEST_MAX_OUTPUT_TOKENS,
        ?GeminiUsageTracker $usageTracker = null,
    ): GeminiContentGenerator {
        $translator ??= self::translator();
        if (null === $usageTracker) {
            $usageRepository = $this->createStub(GeminiDailyUsageRepository::class);
            $usageRepository->method('incrementIfBelowLimit')->willReturn(true);
            $usageTracker = new GeminiUsageTracker($usageRepository, new MockClock('2027-01-01'), $translator, 20);
        }

        return new GeminiContentGenerator(
            $httpClient,
            $apiKey,
            $model,
            $translator,
            $apiBaseUrl,
            $timeout,
            $maxDuration,
            $maxResponseBytes,
            $maxErrorResponseBytes,
            $maxOutputTokens,
            $usageTracker
        );
    }

    private static function translator(string $locale = 'fr'): Translator
    {
        $translator = new Translator($locale);
        $translator->addLoader('yaml', new YamlFileLoader());
        $translator->addResource('yaml', dirname(__DIR__, 3).'/translations/messages.fr.yaml', 'fr', 'messages');
        $translator->addResource('yaml', dirname(__DIR__, 3).'/translations/messages.en.yaml', 'en', 'messages');

        return $translator;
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
