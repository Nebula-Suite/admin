<?php

declare(strict_types=1);

namespace Nebula\Roles\Test\Unit\Model;

use Magento\Framework\DataObject;
use Nebula\Roles\Model\PriceRows;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PriceRowsTest extends TestCase
{
    private const STORED_TIER = [
        'website_id' => 0,
        'cust_group' => 32000,
        'price_qty' => '5.0000',
        'price' => '8.000000',
        'percentage_value' => null,
    ];

    /**
     * @return array<string, array{0: array<int, array<string, mixed>>, 1: bool}>
     */
    public static function tierSubmissions(): array
    {
        $row = ['website_id' => '0', 'cust_group' => '32000', 'price_qty' => '5', 'price' => '8.00'];

        return [
            'posted back as the form writes it' => [[$row], true],
            'another amount' => [[['price' => '7.00'] + $row], false],
            'another quantity' => [[['price_qty' => '4'] + $row], false],
            'now a percentage' => [[['percentage_value' => '8'] + $row], false],
            'a second row' => [[$row, ['price_qty' => '9'] + $row], false],
            'row removed' => [[], false],
            'row marked for removal' => [[['delete' => '1'] + $row], false],
        ];
    }

    /**
     * @param array<int, array<string, mixed>> $posted
     */
    #[DataProvider('tierSubmissions')]
    public function testTierPrices(array $posted, bool $unchanged): void
    {
        $rows = new PriceRows();

        $this->assertSame(
            $unchanged,
            $rows->same($rows->tierPrices($posted), $rows->tierPrices([self::STORED_TIER]))
        );
    }

    /**
     * @return array<string, array{0: array<int, object>, 1: bool}>
     */
    public static function optionSubmissions(): array
    {
        $stored = self::option(3, null, null, [self::value(7, '2.00')]);

        return [
            'posted back as arrays' => [
                [self::option(3, '', 'fixed', [['option_type_id' => '7', 'price' => '2', 'price_type' => 'fixed']])],
                true,
            ],
            'unpriced value added' => [
                [self::option(3, null, null, [self::value(7, '2.00'), self::value(null, '0')])],
                true,
            ],
            'another amount' => [[self::option(3, null, null, [self::value(7, '3.00')])], false],
            'another type' => [[self::option(3, null, null, [self::value(7, '2.00', 'percent')])], false],
            'priced value added' => [
                [self::option(3, null, null, [self::value(7, '2.00'), self::value(null, '1')])],
                false,
            ],
            'priced option added' => [[$stored, self::option(null, '4.00', 'fixed', null)], false],
            'priced value removed' => [[self::option(3, null, null, [])], false],
            'priced option removed' => [[], false],
            'unpriced value with an id of elsewhere' => [
                [self::option(3, null, null, [self::value(7, '2.00'), self::value(99, '0')])],
                false,
            ],
            'price set to zero' => [[self::option(3, null, null, [self::value(7, '0')])], false],
            'another kind of option' => [[self::option(3, null, null, [self::value(7, '2.00')], 'field')], false],
        ];
    }

    /**
     * @param array<int, object> $submitted
     */
    #[DataProvider('optionSubmissions')]
    public function testCustomOptionPrices(array $submitted, bool $unchanged): void
    {
        $rows = new PriceRows();
        $stored = [self::option(3, null, null, [self::value(7, '2.000000')])];

        $this->assertSame(
            $unchanged,
            $rows->same($rows->customOptions($submitted), $rows->customOptions($stored))
        );
    }

    public function testValuesOfAnOptionBuiltFromTheFormAreRead(): void
    {
        $option = new class (['values' => [['option_type_id' => 3, 'price' => '2', 'price_type' => 'fixed']]]) extends DataObject {
            public function getOptionId(): int
            {
                return 4;
            }

            public function getPrice(): ?string
            {
                return null;
            }

            public function getPriceType(): ?string
            {
                return null;
            }

            public function getType(): string
            {
                return 'drop_down';
            }

            public function getValues(): ?array
            {
                return null;
            }
        };

        $this->assertSame(
            ['4' => [null, 'fixed', ''], '4.3' => ['2', 'fixed', 'drop_down']],
            (new PriceRows())->customOptions([$option])
        );
    }

    public function testAnUnpricedOptionMayBeRemoved(): void
    {
        $rows = new PriceRows();

        $this->assertTrue($rows->same([], $rows->customOptions([self::option(3, '0.00', 'fixed', null)])));
    }

    public function testBundleItemPrices(): void
    {
        $rows = new PriceRows();
        $bundle = static fn (array ...$links): array => $rows->bundleItems([
            new class ($links) {
                public function __construct(private readonly array $links)
                {
                }

                public function getProductLinks(): array
                {
                    return array_map(static fn (array $link): object => self::link(...$link), $this->links);
                }

                private static function link(?int $id, mixed $price, mixed $type, string $sku = 'item'): object
                {
                    return new class ($id, $price, $type, $sku) {
                        public function __construct(
                            private readonly ?int $id,
                            private readonly mixed $price,
                            private readonly mixed $type,
                            private readonly string $sku
                        ) {
                        }

                        public function getSku(): string
                        {
                            return $this->sku;
                        }

                        public function getId(): ?int
                        {
                            return $this->id;
                        }

                        public function getPrice(): mixed
                        {
                            return $this->price;
                        }

                        public function getPriceType(): mixed
                        {
                            return $this->type;
                        }
                    };
                }
            },
        ]);
        $stored = $bundle([4, '2.5000', '0']);

        $this->assertTrue($rows->same($bundle([4, 2.5, 0]), $stored));
        $this->assertTrue($rows->same($bundle([4, '2.5', 0], [null, '0', 0]), $stored));
        $this->assertTrue($rows->same($bundle([4, '2.5', 0, 'ITEM']), $stored));
        $this->assertFalse($rows->same($bundle([4, '2.5', 0, 'other']), $stored));
        $this->assertFalse($rows->same($bundle([4, '3', 0]), $stored));
        $this->assertFalse($rows->same($bundle([4, '2.5', 1]), $stored));
        $this->assertFalse($rows->same($bundle(), $stored));
        $this->assertFalse($rows->same($bundle([4, '2.5', 0], [99, '0', 0]), $stored));
        $this->assertFalse($rows->same($bundle([4, '2.5', 0], [null, '1', 0]), $stored));
    }

    private static function value(?int $id, string $price, string $type = 'fixed'): object
    {
        return new class ($id, $price, $type) {
            public function __construct(
                private readonly ?int $id,
                private readonly string $price,
                private readonly string $type
            ) {
            }

            public function getOptionTypeId(): ?int
            {
                return $this->id;
            }

            public function getPrice(): string
            {
                return $this->price;
            }

            public function getPriceType(): string
            {
                return $this->type;
            }
        };
    }

    private static function option(
        ?int $id,
        ?string $price,
        ?string $type,
        ?array $values,
        string $kind = 'drop_down'
    ): object {
        return new class ($id, $price, $type, $values, $kind) {
            public function __construct(
                private readonly ?int $id,
                private readonly ?string $price,
                private readonly ?string $type,
                private readonly ?array $values,
                private readonly string $kind
            ) {
            }

            public function getType(): string
            {
                return $this->kind;
            }

            public function getOptionId(): ?int
            {
                return $this->id;
            }

            public function getPrice(): ?string
            {
                return $this->price;
            }

            public function getPriceType(): ?string
            {
                return $this->type;
            }

            public function getValues(): ?array
            {
                return $this->values;
            }
        };
    }
}
