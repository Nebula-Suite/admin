<?php

declare(strict_types=1);

namespace Nebula\Grid\Test\Unit\Model;

use PHPUnit\Framework\TestCase;
use Nebula\Component\Api\V1\SelectionSourceInterface;
use Nebula\Component\Model\Selection\SelectionSourceRegistry;
use Nebula\Grid\Model\PickerLabelResolver;

/**
 * What a picker filter shows for the value it is already filtering on.
 *
 * A picker stores an id. An id on screen is not a filter an admin can read, and
 * a blank control is worse: it says "not filtering" over a grid that is.
 */
class PickerLabelResolverTest extends TestCase
{
    /**
     * @param array<int, array<string, mixed>> $rows
     */
    private function resolver(array $rows, string $alias = 'catalog_category'): PickerLabelResolver
    {
        $source = $this->createStub(SelectionSourceInterface::class);
        $source->method('resolve')->willReturn($rows);

        $registry = $this->createStub(SelectionSourceRegistry::class);
        $registry->method('has')->willReturnCallback(
            static fn (string $requested): bool => $requested === $alias
        );
        $registry->method('get')->willReturn($source);

        return new PickerLabelResolver($registry);
    }

    public function testItNamesAStoredValue(): void
    {
        $resolver = $this->resolver([['id' => 12, 'label' => 'Men / Tops']]);

        self::assertSame('Men / Tops', $resolver->label('catalog_category', '12'));
    }

    /**
     * `label` is the picker contract, but a source written for another purpose
     * already returns `name` or `title`, and wrapping one just to rename a key
     * would be a class per source.
     */
    public function testItFallsBackThroughTheLabelKeys(): void
    {
        self::assertSame('Tops', $this->resolver([['id' => 12, 'name' => 'Tops']])->label('catalog_category', '12'));
        self::assertSame('Tops', $this->resolver([['id' => 12, 'title' => 'Tops']])->label('catalog_category', '12'));
        self::assertSame(
            'Men / Tops',
            $this->resolver([['id' => 12, 'label' => 'Men / Tops', 'name' => 'Tops']])
                ->label('catalog_category', '12')
        );
    }

    /**
     * The case the template turns into "no longer listed": a saved view that
     * outlived the category it filters on.
     */
    public function testAValueThatResolvesToNothingHasNoLabel(): void
    {
        self::assertSame('', $this->resolver([])->label('catalog_category', '99999'));
    }

    public function testNothingToResolveIsNoLabel(): void
    {
        $resolver = $this->resolver([['id' => 12, 'label' => 'Men / Tops']]);

        self::assertSame('', $resolver->label('catalog_category', ''));
        self::assertSame('', $resolver->label('', '12'));
    }

    /**
     * A column naming a source nobody registered is a definition bug. It costs
     * the label, not the grid.
     */
    public function testAnUnknownSourceHasNoLabel(): void
    {
        self::assertSame('', $this->resolver([['label' => 'x']])->label('nope', '12'));
    }

    /**
     * A source that throws while resolving one label must not take the page
     * with it. The grid behind the filter is still correctly filtered.
     */
    public function testASourceThatThrowsCostsOnlyTheLabel(): void
    {
        $source = $this->createStub(SelectionSourceInterface::class);
        $source->method('resolve')->willThrowException(new \RuntimeException('gone'));

        $registry = $this->createStub(SelectionSourceRegistry::class);
        $registry->method('has')->willReturn(true);
        $registry->method('get')->willReturn($source);

        self::assertSame('', (new PickerLabelResolver($registry))->label('catalog_category', '12'));
    }

    /**
     * A row whose label keys are all empty, or not scalar, is no better than no
     * row: the template needs to fall through to its "no longer listed" text
     * rather than render an empty control.
     */
    public function testAnUnusableRowHasNoLabel(): void
    {
        self::assertSame('', $this->resolver([['id' => 12, 'label' => '']])->label('catalog_category', '12'));
        self::assertSame('', $this->resolver([['id' => 12, 'label' => ['a']]])->label('catalog_category', '12'));
        self::assertSame('', $this->resolver([['id' => 12]])->label('catalog_category', '12'));
    }
}
