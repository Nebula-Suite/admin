<?php

declare(strict_types=1);

namespace Nebula\Roles\Test\Unit\Plugin;

use Magento\Catalog\Controller\Adminhtml\Product\Initialization\Helper;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Eav\Attribute;
use Magento\ConfigurableProduct\Model\Product\Type\Configurable;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Exception\AuthorizationException;
use Nebula\Form\Model\Field\FieldAclGuard;
use Nebula\Roles\Plugin\ProtectVariationAttributes;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ProtectVariationAttributesTest extends TestCase
{
    /**
     * @return array<string, array{array<string, mixed>, bool}>
     */
    public static function attributes(): array
    {
        return [
            'configurable attributes' => [['color' => '5', 'size' => '7'], false],
            'price' => [['color' => '5', 'price' => '1'], true],
            'quantity' => [['color' => '5', 'quantity_and_stock_status' => ['qty' => 9]], true],
            'stock data' => [['color' => '5', 'stock_data' => ['qty' => 9]], true],
            'another product' => [['color' => '5', 'entity_id' => 3], true],
            'another attribute' => [['color' => '5', 'name' => 'x'], true],
        ];
    }

    /**
     * @param array<string, mixed> $attributes
     */
    #[DataProvider('attributes')]
    public function testRefusesAnythingButAVariationAttribute(array $attributes, bool $refused): void
    {
        if ($refused) {
            $this->expectException(AuthorizationException::class);
        }

        self::assertNull($this->initialize($attributes, ['price']));
    }

    public function testDoesNotLimitARoleThatMayEditEveryField(): void
    {
        self::assertNull($this->initialize(['price' => '1'], []));
    }

    /**
     * @param array<string, mixed> $attributes
     * @param list<string> $uneditable
     */
    private function initialize(array $attributes, array $uneditable): ?array
    {
        $guard = $this->createStub(FieldAclGuard::class);
        $guard->method('getUneditableAttributes')->willReturn($uneditable);
        $guard->method('isEditable')->willReturnCallback(
            static fn (string $code): bool => !in_array($code, $uneditable, true)
        );

        $eavConfig = $this->createStub(EavConfig::class);
        $eavConfig->method('getAttribute')->willReturnCallback(function (string $type, string $code): Attribute {
            $attribute = $this->createStub(Attribute::class);
            $attribute->method('getAttributeId')->willReturn(in_array($code, ['color', 'size', 'name'], true) ? 1 : null);
            $attribute->method('getAttributeCode')->willReturn($code);

            return $attribute;
        });
        $configurableType = $this->createStub(Configurable::class);
        $configurableType->method('canUseAttribute')->willReturnCallback(
            static fn (Attribute $attribute): bool => $attribute->getAttributeCode() !== 'name'
        );

        $request = $this->createStub(RequestInterface::class);
        $request->method('getParam')->willReturn(
            json_encode([['newProduct' => 1, 'configurable_attribute' => json_encode($attributes)]])
        );

        return (new ProtectVariationAttributes($guard, $configurableType, $eavConfig, $request))
            ->beforeInitialize($this->createStub(Helper::class), $this->createStub(Product::class));
    }
}
