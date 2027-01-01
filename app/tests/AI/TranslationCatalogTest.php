<?php

namespace App\Tests\AI;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

final class TranslationCatalogTest extends TestCase
{
    public function testFrenchAndEnglishCatalogsHaveTheSameKeys(): void
    {
        $translationDirectory = dirname(__DIR__, 2).'/translations';
        $french = Yaml::parseFile($translationDirectory.'/messages.fr.yaml');
        $english = Yaml::parseFile($translationDirectory.'/messages.en.yaml');

        $frenchKeys = self::flattenKeys($french);
        $englishKeys = self::flattenKeys($english);
        sort($frenchKeys);
        sort($englishKeys);

        self::assertSame($frenchKeys, $englishKeys);
    }

    /**
     * @param array<string, mixed> $catalog
     *
     * @return list<string>
     */
    private static function flattenKeys(array $catalog, string $prefix = ''): array
    {
        $keys = [];
        foreach ($catalog as $key => $value) {
            $fullKey = '' === $prefix ? $key : $prefix.'.'.$key;
            if (is_array($value)) {
                array_push($keys, ...self::flattenKeys($value, $fullKey));

                continue;
            }

            $keys[] = $fullKey;
        }

        return $keys;
    }
}
