<?php

declare(strict_types=1);

namespace Nebula\Merchandiser\Test\Unit\Model;

use Magento\Framework\Exception\LocalizedException;
use Nebula\Merchandiser\Api\V1\CardBadgeProviderInterface;
use Nebula\Merchandiser\Model\Card\CardBadgePool;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class CardBadgePoolTest extends TestCase
{
    public function testAnEmptyPoolSaysNothing(): void
    {
        $pool = new CardBadgePool($this->createStub(LoggerInterface::class));

        self::assertSame([], $pool->forPage([1, 2], 5, 0));
    }

    /**
     * The Pro seam: adding a badge is a pool entry and nothing else.
     */
    public function testProvidersStackInPoolOrder(): void
    {
        $pool = new CardBadgePool($this->createStub(LoggerInterface::class), [
            'pinned' => $this->provider([2 => [['label' => 'Pinned', 'tone' => 'accent']]]),
            'new' => $this->provider([
                2 => [['label' => 'New', 'tone' => 'info']],
                3 => [['label' => 'New', 'tone' => 'info']],
            ]),
        ]);

        self::assertSame([
            2 => [['label' => 'Pinned', 'tone' => 'accent'], ['label' => 'New', 'tone' => 'info']],
            3 => [['label' => 'New', 'tone' => 'info']],
        ], $pool->forPage([1, 2, 3], 5, 0));
    }

    public function testProvidersAreAskedOncePerPageWithItsIds(): void
    {
        $provider = $this->createMock(CardBadgeProviderInterface::class);
        $provider->expects(self::once())->method('getBadges')->with([4, 7], 5, 1)->willReturn([]);

        (new CardBadgePool($this->createStub(LoggerInterface::class), ['p' => $provider]))->forPage([4, 7], 5, 1);
    }

    public function testAnUnknownToneAnEmptyLabelOrAProductOffThePageIsDropped(): void
    {
        $pool = new CardBadgePool($this->createStub(LoggerInterface::class), [
            'p' => $this->provider([
                1 => [
                    ['label' => 'Fine', 'tone' => 'ok'],
                    ['label' => 'Sneaky', 'tone' => 'ok" onclick="x'],
                    ['label' => ' ', 'tone' => 'info'],
                ],
                99 => [['label' => 'Elsewhere', 'tone' => 'info']],
            ]),
        ]);

        self::assertSame([1 => [['label' => 'Fine', 'tone' => 'ok']]], $pool->forPage([1], 5, 0));
    }

    public function testAFailingProviderIsLoggedAndSkipped(): void
    {
        $broken = $this->createStub(CardBadgeProviderInterface::class);
        $broken->method('getBadges')->willThrowException(new \RuntimeException('table gone'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error');

        $pool = new CardBadgePool($logger, [
            'broken' => $broken,
            'pinned' => $this->provider([1 => [['label' => 'Pinned', 'tone' => 'accent']]]),
        ]);

        self::assertSame([1 => [['label' => 'Pinned', 'tone' => 'accent']]], $pool->forPage([1], 5, 0));
    }

    public function testAnEntryThatIsNotAProviderIsRefused(): void
    {
        $this->expectException(LocalizedException::class);

        new CardBadgePool($this->createStub(LoggerInterface::class), ['bad' => new \stdClass()]);
    }

    /**
     * @param array<int, list<array{label: string, tone: string}>> $badges
     * @return CardBadgeProviderInterface
     */
    private function provider(array $badges): CardBadgeProviderInterface
    {
        $provider = $this->createStub(CardBadgeProviderInterface::class);
        $provider->method('getBadges')->willReturn($badges);

        return $provider;
    }
}
