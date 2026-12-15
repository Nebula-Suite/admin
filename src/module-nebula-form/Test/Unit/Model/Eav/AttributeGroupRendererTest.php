<?php

declare(strict_types=1);

namespace Nebula\Form\Test\Unit\Model\Eav;

use Magento\Eav\Model\Entity\Attribute\AbstractAttribute;
use Magento\Eav\Model\Entity\Attribute\Group;
use Nebula\Form\Model\Eav\AttributeGroupLoader;
use Nebula\Form\Model\Eav\AttributeGroupRenderer;
use Nebula\Form\Model\Field\EavFieldResolver;
use PHPUnit\Framework\TestCase;

class AttributeGroupRendererTest extends TestCase
{
    public function testHiddenFormAttributesKeepOnlyUnplacedUserDefinedHiddenOnesListedInTheForm(): void
    {
        $loader = $this->loader([
            $this->attribute('bc_balance', true, false, ['adminhtml_customer']),
            $this->attribute('bc_placed', true, false, ['adminhtml_customer']),
            $this->attribute('bc_visible', true, true, ['adminhtml_customer']),
            $this->attribute('bc_system', false, false, ['adminhtml_customer']),
            $this->attribute('bc_other_form', true, false, ['customer_account_edit']),
        ]);

        $result = (new AttributeGroupRenderer($loader, $this->createStub(EavFieldResolver::class)))
            ->getHiddenFormAttributes('customer', [], [], ['bc_placed'], []);

        $this->assertSame(['bc_balance'], array_map(fn ($a) => $a->getAttributeCode(), $result));
    }

    public function testEntityWithoutAnAdminFormCodeHasNone(): void
    {
        $result = (new AttributeGroupRenderer(
            $this->createStub(AttributeGroupLoader::class),
            $this->createStub(EavFieldResolver::class)
        ))->getHiddenFormAttributes('catalog_product', [], [], [], []);

        $this->assertSame([], $result);
    }

    /**
     * @param AbstractAttribute[] $attributes
     */
    private function loader(array $attributes): AttributeGroupLoader
    {
        $group = new class extends Group {
            public function __construct()
            {
            }
        };
        $group->setData('attribute_group_code', 'general');
        $byCode = [];
        foreach ($attributes as $attribute) {
            $byCode[$attribute->getAttributeCode()] = $attribute;
        }

        $loader = $this->createMock(AttributeGroupLoader::class);
        $loader->method('getAttributeGroups')->willReturn([$group]);
        $loader->method('getGroupAttributes')->willReturn($attributes);
        $loader->method('getAttribute')->willReturnCallback(fn (string $e, string $code) => $byCode[$code] ?? null);

        return $loader;
    }

    /**
     * @param string[] $forms
     */
    private function attribute(string $code, bool $userDefined, bool $visible, array $forms): AbstractAttribute
    {
        $attribute = new class extends AbstractAttribute {
            public function __construct()
            {
            }
        };
        $attribute->setData([
            'attribute_code' => $code,
            'frontend_input' => 'text',
            'is_user_defined' => $userDefined,
            'is_visible' => $visible,
            'used_in_forms' => $forms,
        ]);

        return $attribute;
    }
}
