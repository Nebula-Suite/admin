<?php

declare(strict_types=1);

namespace Nebula\System\Test\Unit\Model\Bfcache;

use Nebula\System\Model\Bfcache\BlockerDetector;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class BlockerDetectorTest extends TestCase
{
    /**
     * @return array<string, array{array<string, string>, list<string>}>
     */
    public static function headerProvider(): array
    {
        return [
            'magento built-in fpc' => [
                ['cache-control' => 'no-store, no-cache, must-revalidate, max-age=0'],
                [BlockerDetector::NO_STORE],
            ],
            'upper case token' => [['cache-control' => 'No-Store'], [BlockerDetector::NO_STORE]],
            'public cache' => [['cache-control' => 'public, max-age=86400'], []],
            'no-cache alone is eligible' => [['cache-control' => 'no-cache, must-revalidate'], []],
            'no header' => [[], []],
        ];
    }

    /**
     * @param array<string, string> $headers
     * @param list<string> $expected
     */
    #[DataProvider('headerProvider')]
    public function testDetect(array $headers, array $expected): void
    {
        $this->assertSame($expected, (new BlockerDetector())->detect($headers));
    }
}
