<?php

declare(strict_types=1);

namespace Nebula\System\Test\Unit\Model\Bfcache;

use Nebula\System\Model\Bfcache\BlockerDetector;
use Nebula\System\Model\Bfcache\Checker;
use Nebula\System\Model\Bfcache\HeaderFetcherInterface;
use Nebula\System\Model\Bfcache\PageUrlProviderInterface;
use PHPUnit\Framework\TestCase;

class CheckerTest extends TestCase
{
    private function checker(array $headersByUrl, int $status = 200): Checker
    {
        $urls = $this->createStub(PageUrlProviderInterface::class);
        $urls->method('getUrls')->willReturn([
            'home' => 'https://shop.test/',
            'cart' => 'https://shop.test/checkout/cart/',
        ]);
        $fetcher = new class ($headersByUrl, $status) implements HeaderFetcherInterface {
            public function __construct(private readonly array $headersByUrl, private readonly int $status)
            {
            }

            public function fetch(string $url, ?string $cookie = null): array
            {
                return ['status' => $this->status, 'headers' => $this->headersByUrl[$url]];
            }
        };

        return new Checker($urls, $fetcher, new BlockerDetector());
    }

    public function testProbesEveryPageForBothVisitors(): void
    {
        $results = $this->checker([
            'https://shop.test/' => ['cache-control' => 'public'],
            'https://shop.test/checkout/cart/' => ['cache-control' => 'no-store'],
        ])->check();

        $this->assertCount(4, $results);
        $this->assertSame(['logged out', 'session cookie'], [$results[0]->visitor, $results[1]->visitor]);
    }

    public function testCartBlockerDoesNotCount(): void
    {
        $checker = $this->checker([
            'https://shop.test/' => ['cache-control' => 'public'],
            'https://shop.test/checkout/cart/' => ['cache-control' => 'no-store'],
        ]);

        $this->assertSame([], $checker->blockers($checker->check()));
    }

    public function testStorefrontBlockerIsReportedOnce(): void
    {
        $checker = $this->checker([
            'https://shop.test/' => ['cache-control' => 'no-store', 'x-magento-cache-debug' => 'HIT'],
            'https://shop.test/checkout/cart/' => ['cache-control' => 'no-store'],
        ]);
        $results = $checker->check();

        $this->assertSame([BlockerDetector::NO_STORE], $checker->blockers($results));
        $this->assertSame('HIT', $results[0]->fpc);
        $this->assertTrue($results[0]->isBlocked());
    }

    public function testPageThatDoesNotAnswer200DoesNotCount(): void
    {
        $checker = $this->checker([
            'https://shop.test/' => ['cache-control' => 'no-store'],
            'https://shop.test/checkout/cart/' => ['cache-control' => 'no-store'],
        ], 404);

        $this->assertSame([], $checker->blockers($checker->check()));
    }
}
