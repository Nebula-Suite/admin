<?php

declare(strict_types=1);

namespace Nebula\Media\Test\Unit\Model;

use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Nebula\Media\Api\V1\MediaPathSubscriberInterface;
use Nebula\Media\Model\MediaPathSubscriberPool;

/**
 * Subscribers run after the bytes have already moved, so the interesting behaviour is what
 * happens when one of them fails.
 */
class MediaPathSubscriberPoolTest extends TestCase
{
    private function recorder(string $code, bool $throws = false): MediaPathSubscriberInterface
    {
        return new class ($code, $throws) implements MediaPathSubscriberInterface {
            /** @var array<int, array{0: string, 1: mixed}> */
            public array $calls = [];

            public function __construct(
                private readonly string $code,
                private readonly bool $throws
            ) {
            }

            public function getCode(): string
            {
                return $this->code;
            }

            public function onMoved(array $moves): void
            {
                $this->record('onMoved', $moves);
            }

            public function onDirectoryMoved(string $from, string $to): void
            {
                $this->record('onDirectoryMoved', [$from, $to]);
            }

            public function onDeleted(array $paths): void
            {
                $this->record('onDeleted', $paths);
            }

            public function onDirectoryDeleted(string $path): void
            {
                $this->record('onDirectoryDeleted', $path);
            }

            private function record(string $method, mixed $payload): void
            {
                $this->calls[] = [$method, $payload];

                if ($this->throws) {
                    throw new \RuntimeException('subscriber exploded');
                }
            }
        };
    }

    public function testTheWrongInterfaceIsRefusedAndTheOffenderIsNamed(): void
    {
        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessageMatches('/not_a_subscriber/');

        new MediaPathSubscriberPool($this->createMock(LoggerInterface::class), [
            'not_a_subscriber' => new \stdClass(),
        ]);
    }

    /**
     * One call carrying every path, never one call per path. A folder operation over a few
     * thousand assets must not become a few thousand invocations inside one request.
     */
    public function testMovesArriveAsOneBatchedCall(): void
    {
        $subscriber = $this->recorder('focal');
        $pool = new MediaPathSubscriberPool($this->createMock(LoggerInterface::class), ['focal' => $subscriber]);

        $moves = [
            ['from' => 'wysiwyg/a.jpg', 'to' => 'wysiwyg/b.jpg'],
            ['from' => 'wysiwyg/c.jpg', 'to' => 'wysiwyg/d.jpg'],
        ];
        $pool->moved($moves);

        self::assertSame([['onMoved', $moves]], $subscriber->calls);
    }

    public function testADirectoryMoveIsNotExpandedIntoFileMoves(): void
    {
        $subscriber = $this->recorder('focal');
        $pool = new MediaPathSubscriberPool($this->createMock(LoggerInterface::class), ['focal' => $subscriber]);

        $pool->directoryMoved('wysiwyg/old', 'wysiwyg/new');

        self::assertSame([['onDirectoryMoved', ['wysiwyg/old', 'wysiwyg/new']]], $subscriber->calls);
    }

    /**
     * The bytes are already moved. Throwing out of here would report a failed rename for a
     * rename that succeeded, and the user's obvious next move is to retry against a path that
     * no longer exists.
     */
    public function testAThrowingSubscriberDoesNotFailTheOperation(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())
            ->method('error')
            ->with($this->stringContains('focal'));

        $pool = new MediaPathSubscriberPool($logger, ['focal' => $this->recorder('focal', true)]);

        $pool->moved([['from' => 'a.jpg', 'to' => 'b.jpg']]);
    }

    public function testOneFailingSubscriberDoesNotStopTheOthers(): void
    {
        $second = $this->recorder('history');

        $pool = new MediaPathSubscriberPool($this->createMock(LoggerInterface::class), [
            'focal' => $this->recorder('focal', true),
            'history' => $second,
        ]);

        $pool->deleted(['wysiwyg/gone.jpg']);

        self::assertSame([['onDeleted', ['wysiwyg/gone.jpg']]], $second->calls);
    }

    public function testAnEmptyBatchCallsNobody(): void
    {
        $subscriber = $this->recorder('focal');
        $pool = new MediaPathSubscriberPool($this->createMock(LoggerInterface::class), ['focal' => $subscriber]);

        $pool->moved([]);
        $pool->deleted([]);

        self::assertSame([], $subscriber->calls);
    }
}
