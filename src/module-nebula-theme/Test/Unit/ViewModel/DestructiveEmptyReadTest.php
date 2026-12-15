<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\ViewModel;

use Magento\Catalog\Model\Product;
use Magento\Framework\Acl\AclResource\ProviderInterface as AclResourceProviderInterface;
use Magento\Framework\Acl\RootResource;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Registry;
use Magento\Integration\Api\IntegrationServiceInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Nebula\Theme\ViewModel\IntegrationResourcesTree;
use Nebula\Theme\ViewModel\ProductThumbnailResolver;
use Nebula\Theme\ViewModel\RelatedProducts;

/**
 * Two reads whose empty answer is an instruction to delete.
 *
 * Both feed a form panel that renders one input per item it was given, and both sit in front of a
 * save that treats "no inputs" as "remove everything". The API integration form posts `resource[]`
 * and `Integration\Save` writes that set verbatim; the product form posts `links[<type>][]` and
 * `Helper::setProductLinks()` clears the product's links before rebuilding them from what arrived.
 *
 * So a failed read does not show an empty panel. It shows an empty panel that revokes an
 * integration's API permissions, or deletes every related, up-sell and cross-sell link on a
 * product, the next time somebody presses Save — and until 2026-08-15 it did that without leaving
 * a line anywhere. The estate has been here before: the hidden `category_products` field removed
 * 247 of 347 category assignments by the same mechanism.
 *
 * The fallback itself is pinned as it stands rather than changed; whether these should refuse
 * instead of guessing is P2-B3 and the owner's call. What is asserted here is that the guess is
 * now distinguishable from the truth, in both directions: a failure is reported, and a genuinely
 * empty answer is not.
 */
class DestructiveEmptyReadTest extends TestCase
{
    /** @var list<string> */
    private array $logged = [];

    // ── the integration's API permissions ───────────────────────────────────────────────────────

    public function testStoredIntegrationPermissionsAreReturnedAsStrings(): void
    {
        $tree = $this->integrationTree([7, 'Magento_Sales::sales']);

        $this->assertSame(['7', 'Magento_Sales::sales'], $tree->getSelectedResources());
        $this->assertSame([], $this->logged);
    }

    public function testAFailedIntegrationLookupIsReportedRatherThanReadAsAnEmptyGrant(): void
    {
        $tree = $this->integrationTree(new \RuntimeException('integration service down'), id: 42);

        $this->assertSame([], $tree->getSelectedResources());
        $this->assertCount(1, $this->logged);
        $this->assertStringContainsString('integration 42', $this->logged[0]);
    }

    /**
     * An integration that has genuinely been granted nothing is not a failure, and reporting it as
     * one would fill the log on every visit to a new integration's form.
     */
    public function testAnIntegrationWithNoPermissionsIsNotReportedAsAFailure(): void
    {
        $this->integrationTree([])->getSelectedResources();

        $this->assertSame([], $this->logged);
    }

    /** Nor is the case that never reaches the service: a form for an integration not yet saved. */
    public function testAnUnsavedIntegrationIsNotReportedAsAFailure(): void
    {
        $tree = $this->integrationTree(new \RuntimeException('never called'), id: 0);

        $this->assertSame([], $tree->getSelectedResources());
        $this->assertSame([], $this->logged);
    }

    /** The answer is memoised, so a template reading it twice does not report twice. */
    public function testAFailureIsReportedOncePerRequest(): void
    {
        $tree = $this->integrationTree(new \RuntimeException('down'));

        $tree->getSelectedResources();
        $tree->getSelectedResources();

        $this->assertCount(1, $this->logged);
    }

    // ── the product's links ─────────────────────────────────────────────────────────────────────

    /**
     * @param string $linkType the alias the snippet resolves from the section label
     */
    #[DataProvider('linkTypeProvider')]
    public function testEachLinkTypeReadsItsOwnCollection(string $linkType, string $method): void
    {
        $product = $this->product([$method => [['id' => 3, 'sku' => 'SKU-3']]]);

        $linked = $this->relatedProducts()->getLinkedProducts($product, $linkType);

        $this->assertSame([3], array_column($linked, 'id'));
        $this->assertSame([], $this->logged);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function linkTypeProvider(): array
    {
        return [
            'related' => ['related', 'getRelatedProductCollection'],
            'up-sell' => ['upsell', 'getUpSellProductCollection'],
            'cross-sell' => ['crosssell', 'getCrossSellProductCollection'],
        ];
    }

    public function testAFailedLinkReadIsReportedWithTheProductAndTheLinkType(): void
    {
        $product = $this->product(['getUpSellProductCollection' => new \RuntimeException('collection blew up')]);

        $linked = $this->relatedProducts()->getLinkedProducts($product, 'upsell');

        $this->assertSame([], $linked);
        $this->assertCount(1, $this->logged);
        $this->assertStringContainsString('upsell', $this->logged[0]);
        $this->assertStringContainsString('SKU-PARENT', $this->logged[0]);
        $this->assertStringContainsString('will remove them', $this->logged[0]);
    }

    /** A product with no links of that type is the ordinary case, not an incident. */
    public function testAProductWithNoLinksIsNotReportedAsAFailure(): void
    {
        $product = $this->product(['getRelatedProductCollection' => []]);

        $this->assertSame([], $this->relatedProducts()->getLinkedProducts($product, 'related'));
        $this->assertSame([], $this->logged);
    }

    /** Neither is a form with no product on it yet, which never reaches a collection at all. */
    public function testANewProductIsNotReportedAsAFailure(): void
    {
        $this->assertSame([], $this->relatedProducts()->getLinkedProducts(null, 'related'));
        $this->assertSame([], $this->logged);
    }

    // ── Harness ─────────────────────────────────────────────────────────────────────────────────

    /**
     * @param array<int, mixed>|\Throwable $selected
     */
    private function integrationTree(array|\Throwable $selected, int $id = 3): IntegrationResourcesTree
    {
        $provider = $this->createStub(AclResourceProviderInterface::class);
        $provider->method('getAclResources')->willReturn([]);

        $root = $this->createStub(RootResource::class);
        $root->method('getId')->willReturn('Magento_Backend::all');

        $service = $this->createStub(IntegrationServiceInterface::class);
        if ($selected instanceof \Throwable) {
            $service->method('getSelectedResources')->willThrowException($selected);
        } else {
            $service->method('getSelectedResources')->willReturn($selected);
        }

        // No failed save in the registry, so the stored permissions are what is read.
        $registry = $this->createStub(Registry::class);
        $registry->method('registry')->willReturn(null);

        $request = $this->createStub(RequestInterface::class);
        $request->method('getParam')->willReturn($id);

        return new IntegrationResourcesTree($provider, $root, $service, $registry, $request, $this->logger());
    }

    private function relatedProducts(): RelatedProducts
    {
        $thumbnails = $this->createStub(ProductThumbnailResolver::class);
        $thumbnails->method('resolve')->willReturn('');

        return new RelatedProducts($thumbnails, $this->logger());
    }

    /**
     * A Product stand-in whose three link-collection methods answer per test. It is an anonymous
     * class rather than a stub because the view model asks `method_exists()` before calling, and a
     * doubled class answers that for every method it declares.
     *
     * @param array<string, array<int, array<string, mixed>>|\Throwable> $collections
     */
    private function product(array $collections): Product
    {
        return new class ($collections) extends Product {
            /** @param array<string, array<int, array<string, mixed>>|\Throwable> $collections */
            public function __construct(private array $collections)
            {
            }

            public function getSku(): string
            {
                return 'SKU-PARENT';
            }

            /** @return \ArrayIterator<int, \Magento\Framework\DataObject> */
            public function getRelatedProductCollection(): \ArrayIterator
            {
                return $this->answer('getRelatedProductCollection');
            }

            /** @return \ArrayIterator<int, \Magento\Framework\DataObject> */
            public function getUpSellProductCollection(): \ArrayIterator
            {
                return $this->answer('getUpSellProductCollection');
            }

            /** @return \ArrayIterator<int, \Magento\Framework\DataObject> */
            public function getCrossSellProductCollection(): \ArrayIterator
            {
                return $this->answer('getCrossSellProductCollection');
            }

            /** @return \ArrayIterator<int, \Magento\Framework\DataObject> */
            private function answer(string $method): \ArrayIterator
            {
                $rows = $this->collections[$method] ?? [];
                if ($rows instanceof \Throwable) {
                    throw $rows;
                }

                // The view model calls addAttributeToSelect() and setPositionOrder() on whatever comes
                // back, so the iterator has to accept both and answer itself. Its items are Products because the
                // thumbnail resolver is type-hinted on one.
                return new class (array_map(
                    static fn (array $row): Product => new class ($row) extends Product {
                        /** @param array<string, mixed> $row */
                        public function __construct(private array $row)
                        {
                        }

                        public function getId(): mixed
                        {
                            return $this->row['id'] ?? null;
                        }

                        public function getSku(): string
                        {
                            return (string) ($this->row['sku'] ?? '');
                        }

                        public function getName(): string
                        {
                            return (string) ($this->row['name'] ?? '');
                        }

                        public function getPrice(): mixed
                        {
                            return $this->row['price'] ?? null;
                        }
                    },
                    $rows
                )) extends \ArrayIterator {
                    public function addAttributeToSelect(mixed $attributes): self
                    {
                        return $this;
                    }

                    public function setPositionOrder(): self
                    {
                        return $this;
                    }
                };
            }
        };
    }

    private function logger(): LoggerInterface
    {
        $logger = $this->createStub(LoggerInterface::class);
        $logger->method('error')->willReturnCallback(
            function (string|\Stringable $message): void {
                $this->logged[] = (string) $message;
            }
        );

        return $logger;
    }
}
