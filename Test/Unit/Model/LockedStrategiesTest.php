<?php

declare(strict_types=1);

namespace Nebula\Merchandiser\Test\Unit\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\TestCase;
use Nebula\Merchandiser\Api\V1\OrderStrategyInterface;
use Nebula\Merchandiser\Model\Strategy\LockedStrategies;
use Nebula\Merchandiser\Model\Strategy\ManualStrategy;
use Nebula\Merchandiser\Model\Strategy\StrategyPool;

class LockedStrategiesTest extends TestCase
{
    private const FLAG = 'nebula_pro_marketing/upsell/enabled';

    private const LOCKED = [
        'bestsellers_30d' => 'Bestsellers (30 days)',
        'newest' => 'Newest first',
    ];

    public function testLockedEntriesAreListedWhenThePoolLacksThem(): void
    {
        $locked = $this->locked(new StrategyPool(['manual' => new ManualStrategy()]), true);

        self::assertSame(self::LOCKED, $locked->options());
        self::assertSame('Pro', $locked->getTag());
    }

    /**
     * Installing the strategy replaces its locked option, so the list never
     * shows the same strategy twice.
     */
    public function testAnInstalledStrategyReplacesItsLockedEntry(): void
    {
        $pool = new StrategyPool([
            'manual' => new ManualStrategy(),
            'newest' => $this->strategy('newest'),
        ]);

        self::assertSame(['bestsellers_30d' => 'Bestsellers (30 days)'], $this->locked($pool, true)->options());
    }

    public function testTheFlagSwitchesEveryLockedEntryOff(): void
    {
        $locked = $this->locked(new StrategyPool(['manual' => new ManualStrategy()]), false);

        self::assertSame([], $locked->options());
    }

    /**
     * Listing a code is display only. A request naming it still fails, because
     * the pool is the one place a strategy can run from.
     */
    public function testALockedCodeCannotBeRun(): void
    {
        $pool = new StrategyPool(['manual' => new ManualStrategy()]);
        self::assertArrayHasKey('bestsellers_30d', $this->locked($pool, true)->options());

        $this->expectException(LocalizedException::class);
        $pool->order('bestsellers_30d', [1, 2, 3], 5, 0);
    }

    private function locked(StrategyPool $pool, bool $enabled): LockedStrategies
    {
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('isSetFlag')->willReturnMap([[self::FLAG, 'default', null, $enabled]]);

        return new LockedStrategies($pool, $config, self::LOCKED, 'Pro', self::FLAG);
    }

    private function strategy(string $code): OrderStrategyInterface
    {
        $strategy = $this->createStub(OrderStrategyInterface::class);
        $strategy->method('getCode')->willReturn($code);
        $strategy->method('getLabel')->willReturn(ucfirst($code));
        $strategy->method('order')->willReturnArgument(0);

        return $strategy;
    }
}
