<?php

declare(strict_types=1);

namespace Nebula\Media\Test\Unit\Model;

use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Nebula\Media\Api\V1\MediaThumbnailProviderInterface;
use Nebula\Media\Model\MediaThumbnailPool;
use RuntimeException;

/**
 * The seam that keeps Nebula Pro's thumbnails on the media page.
 *
 * Serving the listing from the index means `Storage::getFilesCollection()` is never built, so
 * Pro's plugin on that method never fires. Without this pool a Pro install would silently lose
 * every thumbnail on the page, most visibly the WebP and AVIF ones Magento's Gd2 adapter cannot
 * decode at all. The ordering rule is therefore the contract, not an implementation detail.
 */
class MediaThumbnailPoolTest extends TestCase
{
    private function provider(?string $url, bool $throws = false): MediaThumbnailProviderInterface
    {
        return new class ($url, $throws) implements MediaThumbnailProviderInterface {
            public function __construct(
                private readonly ?string $url,
                private readonly bool $throws
            ) {
            }

            public function getThumbnailUrl(string $relativePath): ?string
            {
                if ($this->throws) {
                    throw new RuntimeException('provider exploded');
                }

                return $this->url;
            }
        };
    }

    private function pool(array $providers, ?LoggerInterface $logger = null): MediaThumbnailPool
    {
        return new MediaThumbnailPool($logger ?? $this->createMock(LoggerInterface::class), $providers);
    }

    public function testTheFirstNonNullAnswerWins(): void
    {
        $pool = $this->pool([
            'pro' => $this->provider('https://shop.test/nebula/cache/a.webp'),
            'cache' => $this->provider('https://shop.test/media/nebula/thumbs/ab/cd/deadbeef.jpg'),
        ]);

        self::assertSame('https://shop.test/nebula/cache/a.webp', $pool->getThumbnailUrl('wysiwyg/a.png'));
    }

    /**
     * A provider says "not mine" by answering null, without knowing what else is registered.
     */
    public function testADecliningProviderFallsThroughToTheNext(): void
    {
        $pool = $this->pool([
            'pro' => $this->provider(null),
            'route' => $this->provider('https://shop.test/route'),
        ]);

        self::assertSame('https://shop.test/route', $pool->getThumbnailUrl('wysiwyg/a.png'));
    }

    /**
     * A thumbnail is decoration on a row that is otherwise correct. Losing one must cost a tile
     * its preview, never the merchant the listing.
     */
    public function testAThrowingProviderIsSkippedAndLogged(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning');

        $pool = $this->pool([
            'pro' => $this->provider(null, true),
            'route' => $this->provider('https://shop.test/route'),
        ], $logger);

        self::assertSame('https://shop.test/route', $pool->getThumbnailUrl('wysiwyg/a.png'));
    }

    public function testNullWhenNobodyWillServeIt(): void
    {
        self::assertNull($this->pool(['a' => $this->provider(null)])->getThumbnailUrl('wysiwyg/a.png'));
        self::assertNull($this->pool([])->getThumbnailUrl('wysiwyg/a.png'));
    }

    /** An empty string is a provider getting it wrong, not an answer. */
    public function testAnEmptyStringIsTreatedAsNoAnswer(): void
    {
        $pool = $this->pool([
            'broken' => $this->provider(''),
            'route' => $this->provider('https://shop.test/route'),
        ]);

        self::assertSame('https://shop.test/route', $pool->getThumbnailUrl('wysiwyg/a.png'));
    }

    public function testTheWrongInterfaceIsRefusedAndTheOffenderIsNamed(): void
    {
        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessageMatches('/not_a_provider/');

        $this->pool(['not_a_provider' => new \stdClass()]);
    }
}
