<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\DataProvider;

use Magento\Catalog\Model\Product;
use Magento\CheckoutAgreements\Model\ResourceModel\Agreement\Grid\Collection as AgreementCollection;
use Magento\CheckoutAgreements\Model\ResourceModel\Agreement\Grid\CollectionFactory as AgreementCollectionFactory;
use Magento\Customer\Model\ResourceModel\Customer\Collection as CustomerCollection;
use Magento\Customer\Model\ResourceModel\Customer\CollectionFactory as CustomerCollectionFactory;
use Magento\Eav\Model\ResourceModel\Entity\Attribute\Set\Collection as AttributeSetCollection;
use Magento\Eav\Model\ResourceModel\Entity\Attribute\Set\CollectionFactory as AttributeSetCollectionFactory;
use Magento\Framework\App\RequestInterface;
use Magento\SalesRule\Model\ResourceModel\Coupon\Collection as CouponCollection;
use Magento\SalesRule\Model\ResourceModel\Coupon\CollectionFactory as CouponCollectionFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Nebula\Component\Api\V1\GridDataProviderInterface;
use Nebula\Grid\Model\DataProvider\GridRequestApplier;
use Nebula\Theme\Model\DataProvider\AgreementGridProvider;
use Nebula\Theme\Model\DataProvider\AttributeSetProvider;
use Nebula\Theme\Model\DataProvider\CustomerGridProvider;
use Nebula\Theme\Model\DataProvider\SalesRuleCouponsGridProvider;
use Nebula\Theme\Model\Source\StoreView;

/**
 * Filter only on a declared column. A filter key becomes a database identifier, and
 * `GridRequestApplier::declaredFilters()` is the single place that guarantee lives; these four
 * providers each derived the identifier straight from the request until they were unified. The
 * assertions are on what reaches the collection, because the response looks identical either way.
 *
 * The applier is the real class, not a stub: the guarantee under test is the shared one.
 */
class UndeclaredFilterContractTest extends TestCase
{
    /** @var array<int, array{0: string, 1: mixed}> */
    private array $applied = [];

    #[DataProvider('providers')]
    public function testAFilterOnAnUndeclaredColumnNeverReachesTheCollection(string $which): void
    {
        $provider = $this->provider($which);

        $provider->getData(
            ['columns' => ['name' => ['filter' => 'text']]],
            ['filters' => ['secret_column' => 'x', '1=1' => 'y', 'password_hash' => 'z']]
        );

        $this->assertSame([], $this->applied, 'Nothing outside the declared columns may reach the collection.');
    }

    #[DataProvider('providers')]
    public function testAFilterOnADeclaredColumnStillReachesTheCollection(string $which): void
    {
        $provider = $this->provider($which);

        $provider->getData(
            ['columns' => ['name' => ['filter' => 'text']]],
            ['filters' => ['name' => 'abc']]
        );

        $this->assertSame([['name', ['like' => '%abc%']]], $this->applied);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function providers(): array
    {
        return [
            'customer grid' => ['customer'],
            'attribute sets' => ['attribute-set'],
            'agreements' => ['agreement'],
            'sales rule coupons' => ['coupons'],
        ];
    }

    private function provider(string $which): GridDataProviderInterface
    {
        $applier = new GridRequestApplier();

        return match ($which) {
            'customer' => new CustomerGridProvider(
                $this->factoryFor(CustomerCollectionFactory::class, $this->collection(
                    CustomerCollection::class,
                    filterMethod: 'addAttributeToFilter'
                )),
                $applier
            ),
            'attribute-set' => new AttributeSetProvider(
                $this->factoryFor(AttributeSetCollectionFactory::class, $this->collection(
                    AttributeSetCollection::class
                )),
                $this->product(),
                $applier
            ),
            'agreement' => new AgreementGridProvider(
                $this->factoryFor(AgreementCollectionFactory::class, $this->collection(
                    AgreementCollection::class
                )),
                $this->createStub(StoreView::class),
                $applier
            ),
            'coupons' => new SalesRuleCouponsGridProvider(
                $this->factoryFor(CouponCollectionFactory::class, $this->collection(
                    CouponCollection::class,
                    chained: ['addRuleToFilter', 'addGeneratedCouponsFilter']
                )),
                $this->requestWithRuleId(),
                $applier
            ),
        };
    }

    /**
     * @template T of object
     * @param class-string<T> $factoryClass
     * @param MockObject $collection
     * @return T
     */
    private function factoryFor(string $factoryClass, MockObject $collection): object
    {
        $factory = $this->createStub($factoryClass);
        $factory->method('create')->willReturn($collection);

        return $factory;
    }

    /**
     * A collection that records filters and answers every read the providers make after them.
     *
     * @param class-string $class
     * @param string $filterMethod
     * @param string[] $chained
     */
    private function collection(
        string $class,
        string $filterMethod = 'addFieldToFilter',
        array $chained = []
    ): MockObject {
        $collection = $this->createMock($class);
        $collection->method($filterMethod)->willReturnCallback(
            function ($field, $condition = null) use ($collection) {
                $this->applied[] = [$field, $condition];

                return $collection;
            }
        );
        foreach ($chained as $method) {
            $collection->method($method)->willReturn($collection);
        }
        $collection->method('getIterator')->willReturn(new \ArrayIterator([]));
        $collection->method('toArray')->willReturn(['items' => []]);
        $collection->method('getSize')->willReturn(0);

        return $collection;
    }

    private function product(): Product
    {
        $resource = new class {
            public function getTypeId(): int
            {
                return 4;
            }
        };

        $product = $this->createStub(Product::class);
        $product->method('getResource')->willReturn($resource);

        return $product;
    }

    private function requestWithRuleId(): RequestInterface
    {
        $request = $this->createStub(RequestInterface::class);
        $request->method('getParam')->willReturnCallback(
            static fn (string $key, mixed $default = null): mixed => $key === 'id' ? '7' : $default
        );

        return $request;
    }

    protected function setUp(): void
    {
        $this->applied = [];
    }
}
