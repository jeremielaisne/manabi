<?php

namespace App\Tests\AI;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Dotenv\Dotenv;

final class GeminiConfigurationTest extends TestCase
{
    public function testCommittedEnvironmentDefaultsPreserveGeminiBehaviorWithoutASecret(): void
    {
        $content = file_get_contents(dirname(__DIR__, 2).'/.env');
        self::assertNotFalse($content);
        $environment = (new Dotenv())->parse($content);

        self::assertSame('', $environment['GEMINI_API_KEY']);
        self::assertSame('https://generativelanguage.googleapis.com/v1beta/models/', $environment['GEMINI_API_BASE_URL']);
        self::assertSame('180', $environment['GEMINI_TIMEOUT']);
        self::assertSame('240', $environment['GEMINI_MAX_DURATION']);
        self::assertSame('2565536', $environment['GEMINI_MAX_RESPONSE_BYTES']);
        self::assertSame('65536', $environment['GEMINI_MAX_ERROR_RESPONSE_BYTES']);
        self::assertSame('8000', $environment['GEMINI_MAX_OUTPUT_TOKENS']);
        self::assertSame('20', $environment['GEMINI_DAILY_LIMIT']);
    }
}
