<?php

declare(strict_types=1);

namespace Nebula\Form\Test\Unit\Model\Form;

use Nebula\Form\Api\V1\StoreScopeAvailabilityInterface;
use Nebula\Form\Model\Form\StoreScopeAvailability;
use PHPUnit\Framework\TestCase;

class StoreScopeAvailabilityTest extends TestCase
{
    public function testNoProvidersTakesNothing(): void
    {
        self::assertSame([], (new StoreScopeAvailability())->getTaken('form', 'store_ids', null));
    }

    public function testMergesProvidersAndKeepsFirstReason(): void
    {
        $first = $this->createMock(StoreScopeAvailabilityInterface::class);
        $first->expects(self::once())->method('getTaken')
            ->with('skin_campaign', 'store_ids', '7')
            ->willReturn([2 => 'Spring sale']);
        $second = $this->createMock(StoreScopeAvailabilityInterface::class);
        $second->method('getTaken')->willReturn(['2' => 'Other', '3' => 'Summer']);

        $pool = new StoreScopeAvailability(['a' => $first, 'b' => $second]);

        self::assertSame(
            ['2' => 'Spring sale', '3' => 'Summer'],
            $pool->getTaken('skin_campaign', 'store_ids', '7')
        );
    }
}
