<?php

declare(strict_types=1);

namespace Nebula\Roles\Test\Unit\Plugin;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Controller\Adminhtml\Product\Initialization\Helper;
use Magento\Catalog\Model\Product;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Exception\AuthorizationException;
use Nebula\Form\Model\Field\FieldAclGuard;
use Nebula\Roles\Plugin\ProtectVariationPrices;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ProtectVariationPricesTest extends TestCase
{
    /**
     * @return array<string, array{array<string, mixed>, bool}>
     */
    public static function rows(): array
    {
        $existing = ['id' => 7, 'newProduct' => 0, 'was_changed' => true];
        $new = ['newProduct' => 1];

        return [
            'existing, changed' => [$existing + ['price' => '1'], true],
            'existing, emptied' => [$existing + ['price' => ''], true],
            'existing, same' => [$existing + ['price' => '12.00'], false],
            'existing, not posted' => [$existing, false],
            'existing, skipped by core' => [['id' => 7, 'newProduct' => 0, 'price' => '1'], false],
            'new, own price' => [$new + ['price' => '4'], true],
            'new, empty' => [$new + ['price' => ''], false],
            'new, the parent price' => [$new + ['price' => '10'], false],
        ];
    }

    /**
     * @param array<string, mixed> $row
     */
    #[DataProvider('rows')]
    public function testRefusesOnlyAPriceChange(array $row, bool $refused): void
    {
        if ($refused) {
            $this->expectException(AuthorizationException::class);
        }

        self::assertNull($this->initialize($row, false));
    }

    public function testAllowsAnyPriceWithThePermission(): void
    {
        self::assertNull($this->initialize(['newProduct' => 1, 'price' => '4'], true));
    }

    /**
     * @param array<string, mixed> $row
     */
    private function initialize(array $row, bool $allowed): ?array
    {
        $guard = $this->createStub(FieldAclGuard::class);
        $guard->method('isEditable')->willReturn($allowed);
        $repository = $this->createStub(ProductRepositoryInterface::class);
        $repository->method('getById')->willReturn($this->product('12.000000'));
        $request = $this->createStub(RequestInterface::class);
        $request->method('getParam')->willReturnCallback(
            static fn (string $key, mixed $default = null) => $key === 'configurable-matrix-serialized'
                ? json_encode([$row])
                : $default
        );

        return (new ProtectVariationPrices($guard, $repository, $request))
            ->beforeInitialize($this->createStub(Helper::class), $this->product('10.000000'));
    }

    private function product(string $price): Product
    {
        $product = $this->createStub(Product::class);
        $product->method('getData')->willReturn($price);

        return $product;
    }
}
