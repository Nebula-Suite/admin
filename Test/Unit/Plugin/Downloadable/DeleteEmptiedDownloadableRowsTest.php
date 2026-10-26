<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Plugin\Downloadable;

use Magento\Catalog\Model\Product;
use Magento\Downloadable\Api\Data\LinkInterface;
use Magento\Downloadable\Api\Data\SampleInterface;
use Magento\Downloadable\Api\LinkRepositoryInterface;
use Magento\Downloadable\Api\SampleRepositoryInterface;
use Magento\Downloadable\Model\Link\UpdateHandler as LinkUpdateHandler;
use Magento\Downloadable\Model\Sample\UpdateHandler as SampleUpdateHandler;
use Magento\Framework\App\RequestInterface;
use Nebula\Theme\Plugin\Downloadable\DeleteEmptiedDownloadableRows;
use PHPUnit\Framework\TestCase;

/**
 * Core's link and sample update handlers skip their delete pass when the list is empty, so a
 * merchant who removes every link saves and keeps them all. The Nebula section says it was on
 * the page; with that said, an empty list is an instruction and the stored rows go.
 */
class DeleteEmptiedDownloadableRowsTest extends TestCase
{
    /** @var list<int> */
    private array $deletedLinks = [];

    /** @var list<int> */
    private array $deletedSamples = [];

    public function testEmptiedLinksAreDeletedWhenTheSectionPostedItsMarker(): void
    {
        $plugin = $this->plugin([
            'nebula_sections' => ['downloadable'],
            'downloadable' => ['sample' => [['title' => 'Kept']]],
        ]);
        $product = $this->product();

        $result = $plugin->afterExecute($this->createStub(LinkUpdateHandler::class), $product);

        self::assertSame($product, $result);
        self::assertSame([11, 12], $this->deletedLinks);
        self::assertSame([], $this->deletedSamples, 'Only the emptied kind is touched.');
    }

    public function testEmptiedSamplesAreDeletedWhenTheSectionPostedItsMarker(): void
    {
        $plugin = $this->plugin([
            'nebula_sections' => ['downloadable'],
            'downloadable' => ['link' => [['title' => 'Kept']]],
        ]);

        $plugin->afterExecute($this->createStub(SampleUpdateHandler::class), $this->product());

        self::assertSame([31], $this->deletedSamples);
        self::assertSame([], $this->deletedLinks);
    }

    public function testRowsAllMarkedForDeletionCountAsEmpty(): void
    {
        $plugin = $this->plugin([
            'nebula_sections' => ['downloadable'],
            'downloadable' => ['link' => [['link_id' => 11, 'is_delete' => '1']]],
        ]);

        $plugin->afterExecute($this->createStub(LinkUpdateHandler::class), $this->product());

        self::assertSame([11, 12], $this->deletedLinks);
    }

    public function testWithoutTheMarkerAnEmptyListLeavesStoredRowsAlone(): void
    {
        $plugin = $this->plugin(['nebula_sections' => ['grouped']]);

        $plugin->afterExecute($this->createStub(LinkUpdateHandler::class), $this->product());
        $plugin->afterExecute($this->createStub(SampleUpdateHandler::class), $this->product());

        self::assertSame([], $this->deletedLinks, 'Absent section is the guard\'s case, not an instruction.');
        self::assertSame([], $this->deletedSamples);
    }

    public function testAPostedRowLeavesDeletionToCore(): void
    {
        $plugin = $this->plugin([
            'nebula_sections' => ['downloadable'],
            'downloadable' => ['link' => [['link_id' => 11, 'title' => 'Guide']]],
        ]);

        $plugin->afterExecute($this->createStub(LinkUpdateHandler::class), $this->product());

        self::assertSame([], $this->deletedLinks);
    }

    public function testSwitchingTheProductOffDownloadableKeepsItsStoredRows(): void
    {
        $plugin = $this->plugin([
            'nebula_sections' => ['downloadable'],
            'product' => ['is_downloadable' => '0'],
        ]);

        $plugin->afterExecute($this->createStub(LinkUpdateHandler::class), $this->product());
        $plugin->afterExecute($this->createStub(SampleUpdateHandler::class), $this->product());

        self::assertSame([], $this->deletedLinks, 'Core keeps the rows when a product stops being downloadable.');
        self::assertSame([], $this->deletedSamples);
    }

    public function testAnotherProductSavedInTheSameRequestIsNotTouched(): void
    {
        $plugin = $this->plugin(['nebula_sections' => ['downloadable']], 52);

        $plugin->afterExecute($this->createStub(LinkUpdateHandler::class), $this->product(99));

        self::assertSame([], $this->deletedLinks, 'Save & Duplicate saves a copy in the same request.');
    }

    /**
     * @param array<string, mixed> $post
     * @param int|null $requestId
     * @return DeleteEmptiedDownloadableRows
     */
    private function plugin(array $post, ?int $requestId = 52): DeleteEmptiedDownloadableRows
    {
        $request = $this->createStub(RequestInterface::class);
        $request->method('getParam')->willReturnCallback(
            static fn (string $key, mixed $default = null): mixed => match ($key) {
                'id' => $requestId,
                default => $post[$key] ?? $default,
            }
        );

        $links = $this->createStub(LinkRepositoryInterface::class);
        $links->method('getList')->willReturn([$this->link(11), $this->link(12)]);
        $links->method('delete')->willReturnCallback(function (int $id): bool {
            $this->deletedLinks[] = $id;
            return true;
        });

        $samples = $this->createStub(SampleRepositoryInterface::class);
        $samples->method('getList')->willReturn([$this->sample(31)]);
        $samples->method('delete')->willReturnCallback(function (int $id): bool {
            $this->deletedSamples[] = $id;
            return true;
        });

        return new DeleteEmptiedDownloadableRows($request, $links, $samples);
    }

    private function product(int $id = 52): Product
    {
        $product = $this->createStub(Product::class);
        $product->method('getId')->willReturn((string) $id);
        $product->method('getSku')->willReturn('240-LV09');

        return $product;
    }

    private function link(int $id): LinkInterface
    {
        $link = $this->createStub(LinkInterface::class);
        $link->method('getId')->willReturn($id);

        return $link;
    }

    private function sample(int $id): SampleInterface
    {
        $sample = $this->createStub(SampleInterface::class);
        $sample->method('getId')->willReturn($id);

        return $sample;
    }
}
