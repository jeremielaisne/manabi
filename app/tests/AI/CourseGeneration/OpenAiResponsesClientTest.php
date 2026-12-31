<?php

namespace App\Tests\AI\CourseGeneration;

use App\AI\CourseGeneration\CourseGenerationException;
use App\AI\CourseGeneration\GenerationContract;
use App\AI\CourseGeneration\OpenAiResponsesClient;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class OpenAiResponsesClientTest extends TestCase
{
    public function testBuildsResponsesApiRequestWithGenerationInputAndJsonMode(): void
    {
        $request = null;
        $generatedJson = '{"course":{},"lessons":[]}';
        $client = new MockHttpClient(static function (string $method, string $url, array $options) use (&$request, $generatedJson): MockResponse {
            $request = [$method, $url, $options];

            return new MockResponse(self::responseBody($generatedJson));
        });

        $result = $this->apiClient($client)->generate('Strict course rules', '{"subject":"Anglais","theme":"Past tense"}', $this->schema());

        self::assertSame($generatedJson, $result);
        self::assertIsArray($request);
        self::assertSame('POST', $request[0]);
        self::assertSame('https://api.openai.com/v1/responses', $request[1]);
        self::assertContains('Authorization: Bearer test-api-key', $request[2]['headers']);
        self::assertSame(180.0, $request[2]['timeout']);
        self::assertSame(240.0, $request[2]['max_duration']);
        self::assertFalse($request[2]['buffer']);

        $payload = json_decode($request[2]['body'], true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('test-model', $payload['model']);
        self::assertFalse($payload['store']);
        self::assertSame('Strict course rules', $payload['instructions']);
        self::assertSame('{"subject":"Anglais","theme":"Past tense"}', $payload['input']);
        self::assertSame(24_000, $payload['max_output_tokens']);
        self::assertSame('json_schema', $payload['text']['format']['type']);
        self::assertSame('manabi_generated_course', $payload['text']['format']['name']);
        self::assertTrue($payload['text']['format']['strict']);
        self::assertSame(3, $payload['text']['format']['schema']['properties']['lessons']['minItems']);
        self::assertSame(3, $payload['text']['format']['schema']['properties']['lessons']['maxItems']);
        self::assertFalse($payload['text']['format']['schema']['additionalProperties']);
    }

    public function testMissingApiKeyFailsBeforeMakingAnHttpRequest(): void
    {
        $httpClient = new MockHttpClient(new MockResponse(self::responseBody('{}')));

        try {
            (new OpenAiResponsesClient($httpClient, '', 'test-model'))->generate('rules', 'input', $this->schema());
            self::fail('Expected missing API key to be rejected.');
        } catch (CourseGenerationException $exception) {
            self::assertStringContainsString('OPENAI_API_KEY', $exception->getMessage());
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
        }

        self::assertSame(1, $httpClient->getRequestsCount());
    }

    public static function httpErrors(): iterable
    {
        yield 'authentication rejected' => [401, 'authentification'];
        yield 'permission rejected' => [403, 'authentification'];
        yield 'quota or rate limit' => [429, 'quota'];
        yield 'provider unavailable' => [503, 'problème temporaire'];
    }

    public function testNetworkErrorsAreMappedWithoutExposingTransportDetails(): void
    {
        $httpClient = new MockHttpClient(static function (): never {
            throw new TransportException('private network detail');
        });

        try {
            $this->apiClient($httpClient)->generate('rules', 'input', $this->schema());
            self::fail('Expected network error to be reported.');
        } catch (CourseGenerationException $exception) {
            self::assertStringContainsString('Impossible de joindre', $exception->getMessage());
            self::assertStringNotContainsString('private network detail', $exception->getMessage());
        }
    }

    public function testMalformedProviderEnvelopeIsRejected(): void
    {
        $httpClient = new MockHttpClient(new MockResponse('{invalid'));

        $this->expectException(CourseGenerationException::class);
        $this->expectExceptionMessage('réponse malformée');

        $this->apiClient($httpClient)->generate('rules', 'input', $this->schema());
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
        return GenerationContract::openAiSchema(3, 3);
    }

    private function apiClient(MockHttpClient $httpClient): OpenAiResponsesClient
    {
        return new OpenAiResponsesClient($httpClient, 'test-api-key', 'test-model');
    }

    private static function responseBody(string $generatedJson): string
    {
        return json_encode([
            'status' => 'completed',
            'output' => [[
                'type' => 'message',
                'content' => [[
                    'type' => 'output_text',
                    'text' => $generatedJson,
                ]],
            ]],
        ], JSON_THROW_ON_ERROR);
    }
}
