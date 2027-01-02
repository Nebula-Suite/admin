<?php

declare(strict_types=1);

namespace Nebula\Roles\Test\Unit\Model\Import;

use Nebula\Roles\Model\Import\DownloadableLinksColumn;
use PHPUnit\Framework\Attributes\DataProvider;

final class DownloadableLinksColumnTest extends ImportColumnTestCase
{
    private const URL = 'title=L,sort_order=1,url=http://localhost/x.pdf';
    private const FILE = 'title=F,file=import/My File.pdf,sample=http://localhost/s.pdf';

    protected function setUp(): void
    {
        $this->tables = ['downloadable_link' => [
            ['link_url' => 'http://localhost/x.pdf', 'link_file' => null, 'link_type' => 'url', 'price' => '5.0000'],
            [
                'link_url' => null,
                'link_file' => '/m/y/my_file.pdf',
                'link_type' => 'file',
                'sample_url' => 'http://localhost/s.pdf',
                'sample_file' => null,
                'sample_type' => 'url',
                'price' => '2.0000',
            ],
        ]];
    }

    #[DataProvider('cells')]
    public function testACellIsComparedWithTheStoredLinks(string $cell, bool $changes): void
    {
        $this->assertSame($changes, $this->changes($cell));
    }

    /**
     * @return array<string, array{0: string, 1: bool}>
     */
    public static function cells(): array
    {
        return [
            'as stored' => ['group_title=Links,purchased_separately=1,' . self::URL . ',price=5', false],
            'other amount' => [self::URL . ',price=1', true],
            'amount left out is stored as no price' => [self::URL, true],
            'file under the folder core stored it in' => [self::FILE . ',price=2', false],
            'other amount of a file' => [self::FILE . ',price=1', true],
            'same file without its sample is a new link' => ['title=F,file=import/My File.pdf,price=2', true],
            'new link without a price' => ['title=N,price=0,url=http://localhost/n.pdf', false],
            'new link with a price' => ['title=N,price=2,url=http://localhost/n.pdf', true],
            'other amount on the second line' => [self::URL . ',price=5|' . self::FILE . ',price=1', true],
            'id of a stored link' => ['title=N,price=0,url=http://localhost/n.pdf,link_id=1', true],
            'blank cell' => ['', false],
        ];
    }

    public function testANewProductMayOnlyHaveLinksWithoutAPrice(): void
    {
        $this->assertFalse($this->changes(self::URL . ',price=0', null));
        $this->assertTrue($this->changes(self::URL . ',price=5', null));
    }

    public function testLinksAreSoldSeparatelyUnlessTheCellSaysOtherwise(): void
    {
        $column = new DownloadableLinksColumn($this->database());
        $changes = fn (array $row, mixed $stored): bool => $column->changesPurchaseMode($this->import(), $row, $stored);

        $this->assertFalse($changes(['name' => 'x'], '1'));
        $this->assertTrue($changes(['name' => 'x'], '0'));
        $this->assertTrue($changes(['name' => 'x'], null));
        $this->assertTrue($changes(['downloadable_links' => 'purchased_separately=0,' . self::URL], '1'));
        $this->assertFalse($changes(['downloadable_links' => 'purchased_separately=0,' . self::URL], '0'));
    }

    private function changes(string $cell, ?int $linkId = 9): bool
    {
        return (new DownloadableLinksColumn($this->database()))
            ->changesPrice($this->import(), ['downloadable_links' => $cell], $linkId);
    }
}
