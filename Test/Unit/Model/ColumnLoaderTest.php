<?php

declare(strict_types=1);

namespace Nebula\Grid\Test\Unit\Model;

use PHPUnit\Framework\TestCase;
use Nebula\Component\Model\OptionSourceResolver;
use Nebula\Grid\Model\ColumnLoader;

class ColumnLoaderTest extends TestCase
{
    public function testColumnsAreSortedByPosition(): void
    {
        $loader = new ColumnLoader($this->createStub(OptionSourceResolver::class));

        $columns = $loader->load([
            'columns' => [
                'c' => ['position' => 30, 'label' => 'C'],
                'a' => ['position' => 10, 'label' => 'A'],
                'b' => ['position' => 20, 'label' => 'B'],
            ],
        ]);

        $this->assertSame(['a', 'b', 'c'], array_keys($columns));
    }

    public function testColumnsWithMissingPositionSortAsZero(): void
    {
        $loader = new ColumnLoader($this->createStub(OptionSourceResolver::class));

        $columns = $loader->load([
            'columns' => [
                'a' => ['label' => 'A'],
                'b' => ['position' => 5, 'label' => 'B'],
                'c' => ['position' => -5, 'label' => 'C'],
            ],
        ]);

        $this->assertSame(['c', 'a', 'b'], array_keys($columns));
    }

    public function testFilterOptionsSourceIsResolvedWhenFilterOptionsEmpty(): void
    {
        $resolver = $this->createMock(OptionSourceResolver::class);
        $resolver->expects($this->once())
            ->method('toLabelMap')
            ->with('status.alias')
            ->willReturn(['1' => 'Active', '0' => 'Inactive']);

        $loader = new ColumnLoader($resolver);
        $columns = $loader->load([
            'columns' => [
                'status' => [
                    'position' => 10,
                    'filterOptionsSource' => 'status.alias',
                ],
            ],
        ]);

        $this->assertSame(['1' => 'Active', '0' => 'Inactive'], $columns['status']['filterOptions']);
    }

    public function testFilterOptionsSourceSkippedWhenFilterOptionsAlreadySet(): void
    {
        $resolver = $this->createMock(OptionSourceResolver::class);
        $resolver->expects($this->never())->method('toLabelMap');

        $loader = new ColumnLoader($resolver);
        $columns = $loader->load([
            'columns' => [
                'status' => [
                    'filterOptionsSource' => 'status.alias',
                    'filterOptions' => ['already' => 'set'],
                ],
            ],
        ]);

        $this->assertSame(['already' => 'set'], $columns['status']['filterOptions']);
    }

    public function testReturnsEmptyArrayWhenDefinitionHasNoColumns(): void
    {
        $loader = new ColumnLoader($this->createStub(OptionSourceResolver::class));
        $this->assertSame([], $loader->load([]));
    }

    /**
     * A label written in a definition is a developer string and is translated.
     * A label a source returned is merchant data — a category name, a store
     * name — and translating it lets a matching translation string rewrite the
     * merchant's own words. The marker is how the filter template tells them
     * apart, and it is the only thing standing between a category called
     * "Search" and a dropdown that renames it.
     */
    public function testASourceResolvedOptionMapIsMarkedAsData(): void
    {
        $resolver = $this->createStub(OptionSourceResolver::class);
        $resolver->method('toLabelMap')->willReturn(['2' => 'Default Category']);

        $columns = (new ColumnLoader($resolver))->load([
            'columns' => [
                'category_id' => ['position' => 10, 'filterOptionsSource' => 'nebula.catalog.category_path'],
            ],
        ]);

        self::assertFalse($columns['category_id']['filterOptionsTranslate']);
    }

    public function testInlineOptionsAreLeftTranslatable(): void
    {
        $columns = (new ColumnLoader($this->createStub(OptionSourceResolver::class)))->load([
            'columns' => [
                'status' => ['position' => 10, 'filterOptions' => ['1' => 'Enabled', '2' => 'Disabled']],
            ],
        ]);

        self::assertArrayNotHasKey('filterOptionsTranslate', $columns['status']);
    }
}
