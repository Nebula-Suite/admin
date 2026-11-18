<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\Selection;

use Magento\Backend\Model\UrlInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Nebula\Theme\Model\OptionSource\CategoryPathOptions;
use Nebula\Theme\Model\Selection\CategorySource;

/**
 * The searchable half of the product grid's category filter.
 *
 * The matching rule is the part worth pinning. A substring test reads as the
 * obvious implementation and was wrong in a way only a real catalogue shows:
 * "Women" contains "men", so searching "men tops" returned the women's
 * categories alongside the men's. On a filter that is not a cosmetic miss, it
 * is the wrong result set, arrived at confidently.
 */
class CategorySourceTest extends TestCase
{
    /** @var array<int, string> */
    private const PATHS = [
        2 => 'Default Category',
        11 => 'Default Category / Men',
        12 => 'Default Category / Men / Tops',
        15 => 'Default Category / Men / Tops / Hoodies & Sweatshirts',
        20 => 'Default Category / Women',
        21 => 'Default Category / Women / Tops',
        26 => 'Default Category / Women / Tops / Bras & Tanks',
        4 => 'Default Category / Gear / Bags',
    ];

    /** @var array<int, string> */
    private const NAMES = [
        2 => 'Default Category',
        11 => 'Men',
        12 => 'Tops',
        15 => 'Hoodies & Sweatshirts',
        20 => 'Women',
        21 => 'Tops',
        26 => 'Bras & Tanks',
        4 => 'Bags',
    ];

    private function source(): CategorySource
    {
        $categories = $this->createStub(CategoryPathOptions::class);
        $categories->method('getLabels')->willReturn(self::PATHS);
        $categories->method('getNames')->willReturn(self::NAMES);

        $urlBuilder = $this->createStub(UrlInterface::class);
        $urlBuilder->method('getUrl')->willReturnCallback(
            static fn (string $route, array $params): string => '/admin/' . $route . '/id/' . $params['id'] . '/'
        );

        return new CategorySource($categories, $urlBuilder);
    }

    /**
     * @param string $query
     * @param list<string> $expected
     */
    #[DataProvider('queries')]
    public function testMatchingIsAnchoredToWordStarts(string $query, array $expected): void
    {
        $labels = array_column($this->source()->search($query, 1, 50, []), 'label');

        self::assertSame($expected, $labels);
    }

    /**
     * @return array<string, array{0: string, 1: list<string>}>
     */
    public static function queries(): array
    {
        return [
            'the bug: men must not match Women' => [
                'men tops',
                [
                    'Default Category / Men / Tops',
                    'Default Category / Men / Tops / Hoodies & Sweatshirts',
                ],
            ],
            'a term may start a word mid-label' => [
                'sweat',
                ['Default Category / Men / Tops / Hoodies & Sweatshirts'],
            ],
            'terms may arrive in any order' => [
                'tops men',
                [
                    'Default Category / Men / Tops',
                    'Default Category / Men / Tops / Hoodies & Sweatshirts',
                ],
            ],
            'separators need not be typed' => [
                'gear bags',
                ['Default Category / Gear / Bags'],
            ],
            'case is ignored' => [
                'BAGS',
                ['Default Category / Gear / Bags'],
            ],
            'a term matching nothing matches nothing' => ['kayaks', []],
            'an empty query browses' => [
                '',
                [
                    'Default Category',
                    'Default Category / Men',
                    'Default Category / Men / Tops',
                    'Default Category / Men / Tops / Hoodies & Sweatshirts',
                    'Default Category / Women',
                    'Default Category / Women / Tops',
                    'Default Category / Women / Tops / Bras & Tanks',
                    'Default Category / Gear / Bags',
                ],
            ],
        ];
    }

    /**
     * A term with regex meaning is a term, not a pattern. "Bras & Tanks" is a
     * real category name and an admin may well type the ampersand.
     */
    public function testAQueryIsNotAPattern(): void
    {
        self::assertSame(
            ['Default Category / Women / Tops / Bras & Tanks'],
            array_column($this->source()->search('bras &', 1, 50, []), 'label')
        );
        self::assertSame([], array_column($this->source()->search('.*', 1, 50, []), 'label'));
    }

    public function testResultsArePaged(): void
    {
        $source = $this->source();

        $first = array_column($source->search('', 1, 3, []), 'label');
        $second = array_column($source->search('', 2, 3, []), 'label');

        self::assertCount(3, $first);
        self::assertCount(3, $second);
        self::assertSame([], array_intersect($first, $second));
        self::assertSame('Default Category', $first[0]);
    }

    /**
     * The endpoint asks for one row more than it shows, to learn whether a
     * further page exists. A page beyond the end is empty, not the last page
     * again.
     */
    public function testAPageBeyondTheEndIsEmpty(): void
    {
        self::assertSame([], $this->source()->search('', 99, 20, []));
    }

    public function testExcludedIdsAreOmitted(): void
    {
        $labels = array_column($this->source()->search('tops', 1, 50, [12, '21']), 'label');

        self::assertSame(
            [
                'Default Category / Men / Tops / Hoodies & Sweatshirts',
                'Default Category / Women / Tops / Bras & Tanks',
            ],
            $labels
        );
    }

    /**
     * A row carries the path as its label, because that is what the filter shows
     * and what makes two categories called Tops tellable apart, and the leaf
     * name beside it for anything that wants the short form. The url is what
     * makes it a Cmd-K palette row; without one the palette skips the category.
     */
    public function testARowCarriesThePathTheLeafNameAndTheEditUrl(): void
    {
        self::assertSame(
            [[
                'id' => 4,
                'label' => 'Default Category / Gear / Bags',
                'name' => 'Bags',
                'url' => '/admin/catalog/category/edit/id/4/',
            ]],
            $this->source()->search('bags', 1, 50, [])
        );
    }

    public function testResolveNamesAStoredId(): void
    {
        self::assertSame(
            [[
                'id' => 12,
                'label' => 'Default Category / Men / Tops',
                'name' => 'Tops',
                'url' => '/admin/catalog/category/edit/id/12/',
            ]],
            $this->source()->resolve(['12'])
        );
    }

    /**
     * A saved view can outlive the category it points at. Resolving to nothing
     * is how the filter learns to say "no longer listed" instead of showing a
     * bare id, so it must not invent a row.
     */
    public function testResolveReturnsNothingForACategoryThatIsGone(): void
    {
        self::assertSame([], $this->source()->resolve(['99999']));
    }

    public function testItRequiresCategoryAccess(): void
    {
        self::assertSame('Magento_Catalog::categories', $this->source()->getAclResource());
    }
}
