<?php

declare(strict_types=1);

namespace Nebula\Directive\Test\Unit\Model;

use Magento\Variable\Model\Source\Variables;
use Magento\Variable\Model\Variable;
use PHPUnit\Framework\TestCase;
use Nebula\Directive\Model\VariableProvider;

/**
 * The variable picker's list.
 *
 * Every entry carries the directive text that gets inserted into page content,
 * and the two kinds are not interchangeable: a store config value is
 * `{{config path="..."}}` and a custom variable is `{{customVar code=...}}`.
 * Emitting the wrong one produces a directive that renders as nothing on the
 * storefront, which looks like a content mistake rather than a picker bug.
 */
class VariableProviderTest extends TestCase
{
    /**
     * @param list<array<string, mixed>> $defaults
     * @param list<array<string, mixed>> $custom
     */
    private function provider(array $defaults = [], array $custom = []): VariableProvider
    {
        $defaultVariables = $this->createStub(Variables::class);
        $defaultVariables->method('getData')->willReturn($defaults);

        $collection = new class ($custom) {
            /** @param list<array<string, mixed>> $rows */
            public function __construct(private array $rows)
            {
            }

            /** @return list<array<string, mixed>> */
            public function toOptionArray(): array
            {
                return $this->rows;
            }
        };

        $variableModel = $this->createStub(Variable::class);
        $variableModel->method('getCollection')->willReturn($collection);

        return new VariableProvider($variableModel, $defaultVariables);
    }

    public function testAConfigVariableBecomesAConfigDirective(): void
    {
        $variables = $this->provider(
            [['label' => 'Store Name', 'value' => 'general/store_information/name', 'group_label' => 'Store Info']]
        )->getAll()['variables'];

        $this->assertSame('Store Name', $variables[0]['label']);
        $this->assertSame('Store Info', $variables[0]['group']);
        $this->assertSame('default', $variables[0]['type']);
        $this->assertSame(
            '{{config path="general/store_information/name"}}',
            $variables[0]['directive']
        );
    }

    public function testACustomVariableBecomesACustomVarDirective(): void
    {
        $variables = $this->provider([], [['label' => 'Shop Name', 'value' => 'shop_name']])
            ->getAll()['variables'];

        $this->assertSame('custom', $variables[0]['type']);
        $this->assertSame('Custom Variables', $variables[0]['group']);
        $this->assertSame('{{customVar code=shop_name}}', $variables[0]['directive']);
    }

    /** The two kinds share one list, defaults first. */
    public function testBothKindsAppearInOneList(): void
    {
        $variables = $this->provider(
            [['label' => 'Store Name', 'value' => 'general/store_information/name']],
            [['label' => 'Shop Name', 'value' => 'shop_name']]
        )->getAll()['variables'];

        $this->assertSame(['default', 'custom'], array_column($variables, 'type'));
    }

    /** A config variable with no group still renders; it just has no heading. */
    public function testAMissingGroupLabelIsEmptyRatherThanMissing(): void
    {
        $variables = $this->provider([['label' => 'X', 'value' => 'a/b/c']])->getAll()['variables'];

        $this->assertSame('', $variables[0]['group']);
    }

    public function testAnInstallWithNoVariablesYieldsAnEmptyList(): void
    {
        $this->assertSame(['variables' => []], $this->provider()->getAll());
    }

    /**
     * The lookup turns the list into something the editor can resolve a
     * directive back to when rendering an existing document.
     */
    public function testTheLookupIsKeyedByTypeAndCode(): void
    {
        $lookup = $this->provider(
            [['label' => 'Store Name', 'value' => 'general/store_information/name']],
            [['label' => 'Shop Name', 'value' => 'shop_name']]
        )->getLookup();

        $this->assertSame(
            ['default:general/store_information/name', 'custom:shop_name'],
            array_keys($lookup)
        );
        $this->assertSame('Shop Name', $lookup['custom:shop_name']['label']);
    }

    /**
     * The key must be composite. A custom variable and a config path could
     * otherwise collide and one would silently overwrite the other in the
     * lookup, resolving to the wrong directive.
     */
    public function testTheSameCodeInBothKindsDoesNotCollide(): void
    {
        $lookup = $this->provider(
            [['label' => 'From config', 'value' => 'shop_name']],
            [['label' => 'From custom', 'value' => 'shop_name']]
        )->getLookup();

        $this->assertCount(2, $lookup);
        $this->assertSame('From config', $lookup['default:shop_name']['label']);
        $this->assertSame('From custom', $lookup['custom:shop_name']['label']);
    }

    public function testTheLookupKeyIsBuiltTheSameWayCallersBuildIt(): void
    {
        $this->assertSame('custom:shop_name', $this->provider()->getLookupKey('custom', 'shop_name'));
    }
}
