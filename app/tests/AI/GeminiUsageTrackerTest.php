<?php

namespace App\Tests\AI;

use App\AI\ContentGenerationException;
use App\AI\GeminiContentGenerator;
use App\AI\GeminiUsageTracker;
use App\Enum\ContentGenerationErrorCategory;
use App\Repository\GeminiDailyUsageRepository;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\Translation\TranslatorInterface;

final class GeminiUsageTrackerTest extends WebTestCase
{
    private KernelBrowser $client;
    private GeminiDailyUsageRepository $usageRepository;
    private MockClock $clock;
    private TranslatorInterface $translator;
    private GeminiUsageTracker $tracker;

    /**
     * @var array<string, array{server_exists: bool, server: mixed, env_exists: bool, env: mixed, process: string|false}>
     */
    private array $originalEnvironment = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setEnvironmentVariable('APP_ENV', 'test');
        $this->setEnvironmentVariable('DATABASE_URL', 'sqlite:///:memory:');

        $this->client = static::createClient();
        $this->client->disableReboot();
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->getConfiguration()->setUseSchemaEditorApi(true);
        (new SchemaTool($entityManager))->createSchema($entityManager->getMetadataFactory()->getAllMetadata());

        $this->usageRepository = static::getContainer()->get(GeminiDailyUsageRepository::class);
        $this->translator = static::getContainer()->get(TranslatorInterface::class);
        $this->clock = new MockClock('2027-01-01T22:59:59+00:00');
        $this->tracker = new GeminiUsageTracker($this->usageRepository, $this->clock, $this->translator, 20);
    }

    protected function tearDown(): void
    {
        foreach ($this->originalEnvironment as $name => $values) {
            if ($values['server_exists']) {
                $_SERVER[$name] = $values['server'];
            } else {
                unset($_SERVER[$name]);
            }

            if ($values['env_exists']) {
                $_ENV[$name] = $values['env'];
            } else {
                unset($_ENV[$name]);
            }

            if (false === $values['process']) {
                putenv($name);
            } else {
                putenv($name.'='.$values['process']);
            }
        }

        parent::tearDown();
    }

    public function testStartsAtZeroAndPersistsAnAuthorizedCall(): void
    {
        self::assertSame(0, $this->tracker->getTodayCallCount());

        $this->tracker->recordCallOrFail();

        self::assertSame(1, $this->tracker->getTodayCallCount());
        self::assertSame(20, $this->tracker->getDailyLimit());
    }

    public function testAllowsTheTwentiethCallAndRejectsTheTwentyFirst(): void
    {
        for ($call = 1; $call < 20; ++$call) {
            $this->tracker->recordCallOrFail();
        }

        $httpClient = new MockHttpClient(new MockResponse(self::successResponse()));
        self::assertSame('{}', $this->generator($httpClient)->generate('rules', 'input'));
        self::assertSame(20, $this->tracker->getTodayCallCount());

        try {
            $this->generator($httpClient)->generate('rules', 'input');
            self::fail('The twenty-first call should be rejected.');
        } catch (ContentGenerationException $exception) {
            self::assertSame(ContentGenerationErrorCategory::DailyLimitReached, $exception->category);
        }

        self::assertSame(1, $httpClient->getRequestsCount());
        self::assertSame(20, $this->tracker->getTodayCallCount());
    }

    public function testProviderFailureStillConsumesAnAuthorizedCall(): void
    {
        $httpClient = new MockHttpClient(new MockResponse('provider failure', ['http_code' => 503]));

        try {
            $this->generator($httpClient)->generate('rules', 'input');
            self::fail('The provider error should be reported.');
        } catch (ContentGenerationException $exception) {
            self::assertSame(ContentGenerationErrorCategory::GeminiHttp, $exception->category);
            self::assertSame(503, $exception->httpStatus);
        }

        self::assertSame(1, $httpClient->getRequestsCount());
        self::assertSame(1, $this->tracker->getTodayCallCount());
    }

    public function testParisMidnightStartsANewCounterAndKeepsPreviousDays(): void
    {
        $this->tracker->recordCallOrFail();
        self::assertSame(1, $this->tracker->getTodayCallCount());

        $this->clock->modify('+2 seconds');
        self::assertSame(0, $this->tracker->getTodayCallCount());
        $this->tracker->recordCallOrFail();
        self::assertSame(1, $this->tracker->getTodayCallCount());

        $this->clock->modify('-2 seconds');
        self::assertSame(1, $this->tracker->getTodayCallCount());
        $this->clock->modify('+2 seconds');
        self::assertSame(1, $this->tracker->getTodayCallCount());
    }

    private function generator(MockHttpClient $httpClient): GeminiContentGenerator
    {
        return new GeminiContentGenerator(
            $httpClient,
            'test-api-key',
            'test-model',
            $this->translator,
            'https://generativelanguage.googleapis.com/v1beta/models/',
            180,
            240,
            2_565_536,
            65_536,
            8_000,
            $this->tracker
        );
    }

    private static function successResponse(): string
    {
        return json_encode([
            'candidates' => [[
                'finishReason' => 'STOP',
                'content' => ['parts' => [['text' => '{}']]],
            ]],
        ], JSON_THROW_ON_ERROR);
    }

    private function setEnvironmentVariable(string $name, string $value): void
    {
        $this->originalEnvironment[$name] = [
            'server_exists' => array_key_exists($name, $_SERVER),
            'server' => $_SERVER[$name] ?? null,
            'env_exists' => array_key_exists($name, $_ENV),
            'env' => $_ENV[$name] ?? null,
            'process' => getenv($name),
        ];

        $_SERVER[$name] = $value;
        $_ENV[$name] = $value;
        putenv($name.'='.$value);
    }
}
