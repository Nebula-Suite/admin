<?php

declare(strict_types=1);

namespace Nebula\Media\Test\Unit\Model\ResourceModel;

use Magento\Framework\App\ResourceConnection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Nebula\Media\Model\ListingView;
use Nebula\Media\Model\ResourceModel\AssetIndex;
use ReflectionMethod;

/**
 * The ORDER BY terms must be a LIST, not one comma-joined string.
 *
 * This is a regression test for a bug that made every sort except by name fail outright with
 * "Unknown column 'mtime DESC, basename' in 'order clause'". Zend's `order()` treats a single
 * string as ONE term and quotes it as an identifier, so the comma became part of the column name.
 *
 * It survived because nothing renders a sort control yet, so every listing in the application asked
 * for the one ordering that happened to work. It was found by measuring 50,000 rows, not by using
 * the page — which is the argument for measuring the exit criteria rather than asserting them.
 *
 * Asserting the SHAPE here rather than executing SQL: the failure was a string that looked correct
 * and was passed to something that could not parse it, so the thing worth pinning is that the terms
 * arrive separately.
 */
class AssetIndexOrderTest extends TestCase
{
    private ReflectionMethod $order;

    private AssetIndex $index;

    protected function setUp(): void
    {
        $this->index = new AssetIndex($this->createMock(ResourceConnection::class));
        $this->order = new ReflectionMethod($this->index, 'orderExpression');
    }

    public function testNameSortsOnItsOwn(): void
    {
        // No tiebreak needed: basename is already unique within a directory.
        $this->assertSame(['basename ASC'], $this->terms('name', 'asc'));
        $this->assertSame(['basename DESC'], $this->terms('name', 'desc'));
    }

    /**
     * Two terms, separately. One string of "mtime DESC, basename ASC" is what broke.
     *
     */
    #[DataProvider('tiebrokenSorts')]
    public function testEveryOtherSortIsTwoSeparateTerms(string $sort, string $column): void
    {
        $terms = $this->terms($sort, 'desc');

        $this->assertCount(2, $terms, 'the tiebreak must be its own term, not appended with a comma');
        $this->assertSame($column . ' DESC', $terms[0]);
        $this->assertSame('basename ASC', $terms[1]);

        foreach ($terms as $term) {
            $this->assertStringNotContainsString(',', $term, 'a comma inside a term is the original bug');
        }
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function tiebrokenSorts(): array
    {
        return [
            'date' => ['date', 'mtime'],
            'size' => ['size', 'size'],
            'width' => ['width', 'width'],
            'height' => ['height', 'height'],
        ];
    }

    /**
     * The tiebreak is not decoration. Without it two files sharing an mtime can swap places between
     * two requests, which makes a row appear on both pages or on neither.
     */
    public function testTheTiebreakIsAlwaysAscendingWhateverTheDirection(): void
    {
        $this->assertSame('basename ASC', $this->terms('date', 'asc')[1]);
        $this->assertSame('basename ASC', $this->terms('date', 'desc')[1]);
    }

    /**
     * A sort key the client made up must not reach SQL. `ListingView::of()` maps it to 'name'
     * before this is called, and this is the second half of that guarantee.
     */
    public function testAnUnknownSortFallsBackToName(): void
    {
        $this->assertSame(['basename ASC'], $this->terms('; DROP TABLE nebula_media_asset --', 'asc'));
    }

    /**
     * @return string[]
     */
    private function terms(string $sort, string $direction): array
    {
        return (array) $this->order->invoke($this->index, ListingView::of(1, 50, '', $sort, $direction));
    }
}
