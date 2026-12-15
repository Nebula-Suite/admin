<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Test\Unit\ViewModel;

use PHPUnit\Framework\TestCase;
use Nebula\Component\Api\V1\SelectionSourceInterface;
use Nebula\Component\Model\Selection\SelectionSourceRegistry;
use Nebula\LandingPage\ViewModel\PageHub;

class PageHubTest extends TestCase
{
    /**
     * @param array<int, array<string, mixed>> $resolved
     */
    private function viewModel(array $resolved, bool $sourceRegistered = true): PageHub
    {
        $source = $this->createMock(SelectionSourceInterface::class);
        $source->method('resolve')->willReturn($resolved);

        $registry = $this->createMock(SelectionSourceRegistry::class);
        $registry->method('has')->willReturn($sourceRegistered);
        $registry->method('get')->willReturn($source);

        return new PageHub($registry);
    }

    public function testChipsFollowTheStoredOrderRatherThanTheSourcesOwn(): void
    {
        $rows = $this->viewModel([
            ['page_id' => 3, 'title' => 'Eco'],
            ['page_id' => 5, 'title' => 'Bags'],
            ['page_id' => 7, 'title' => 'Black Friday'],
        ])->getSelectedPages([7, 3, 5]);

        self::assertSame([7, 3, 5], array_column($rows, 'page_id'));
    }

    public function testAnIdTheSourceCannotResolveIsDroppedRatherThanRenderedBlank(): void
    {
        $rows = $this->viewModel([['page_id' => 3, 'title' => 'Eco']])->getSelectedPages([3, 99]);

        self::assertSame([3], array_column($rows, 'page_id'));
    }

    public function testNoStoredPagesMeansNoChips(): void
    {
        self::assertSame([], $this->viewModel([])->getSelectedPages(null));
        self::assertSame([], $this->viewModel([])->getSelectedPages([]));
    }

    /** A module that provides the source can be absent; the form must still render. */
    public function testAnUnregisteredSourceYieldsNoChipsRatherThanThrowing(): void
    {
        self::assertSame([], $this->viewModel([], false)->getSelectedPages([3]));
    }
}
