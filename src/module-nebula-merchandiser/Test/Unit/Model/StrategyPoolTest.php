<?php

declare(strict_types=1);

namespace Nebula\Merchandiser\Test\Unit\Model;

use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\TestCase;
use Nebula\Merchandiser\Api\V1\OrderStrategyInterface;
use Nebula\Merchandiser\Model\Strategy\ManualStrategy;
use Nebula\Merchandiser\Model\Strategy\StrategyPool;

class StrategyPoolTest extends TestCase
{
    public function testManualIsTheIdentityAndComesFirst(): void
    {
        $pool = new StrategyPool(['manual' => new ManualStrategy()]);

        self::assertSame([3, 1, 2], $pool->order('manual', [3, 1, 2], 5, 0));
        self::assertSame(['manual' => 'Manual'], $pool->options());
        self::assertTrue($pool->has('manual'));
        self::assertFalse($pool->has('bestsellers_30d'));
    }

    /**
     * The Pro seam: adding a strategy is a pool entry and nothing else.
     */
    public function testAPoolEntryIsTheWholeOfAddingAStrategy(): void
    {
        $pool = new StrategyPool([
            'manual' => new ManualStrategy(),
            'reverse' => $this->strategy('reverse', 'Reverse', static fn (array $ids): array => array_reverse($ids)),
        ]);

        self::assertSame([3, 2, 1], $pool->order('reverse', [1, 2, 3], 5, 0));
        self::assertSame(['manual' => 'Manual', 'reverse' => 'Reverse'], $pool->options());
    }

    public function testAStrategyThatLosesAProductIsRefused(): void
    {
        $pool = new StrategyPool([
            'lossy' => $this->strategy('lossy', 'Lossy', static fn (array $ids): array => array_slice($ids, 1)),
        ]);

        $this->expectException(LocalizedException::class);
        $pool->order('lossy', [1, 2, 3], 5, 0);
    }

    public function testAStrategyThatDuplicatesAProductIsRefused(): void
    {
        $pool = new StrategyPool([
            'dupe' => $this->strategy('dupe', 'Dupe', static fn (array $ids): array => [$ids[0], ...$ids]),
        ]);

        $this->expectException(LocalizedException::class);
        $pool->order('dupe', [1, 2, 3], 5, 0);
    }

    public function testAnUnknownStrategyIsRefusedRatherThanFallingBackToManual(): void
    {
        $pool = new StrategyPool(['manual' => new ManualStrategy()]);

        $this->expectException(LocalizedException::class);
        $pool->get('bestsellers_30d');
    }

    /**
     * @param callable(list<int>): list<int> $order
     */
    private function strategy(string $code, string $label, callable $order): OrderStrategyInterface
    {
        return new class ($code, $label, $order) implements OrderStrategyInterface {
            /** @var callable(list<int>): list<int> */
            private $order;

            public function __construct(private string $code, private string $label, callable $order)
            {
                $this->order = $order;
            }

            public function getCode(): string
            {
                return $this->code;
            }

            public function getLabel(): string
            {
                return $this->label;
            }

            /**
             * @param list<int> $productIds
             * @return list<int>
             */
            public function order(array $productIds, int $categoryId, int $storeId): array
            {
                return ($this->order)($productIds);
            }
        };
    }
}
