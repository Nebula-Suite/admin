<?php

declare(strict_types=1);

namespace Nebula\Form\Test\Unit\Model\Form;

use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\Module\Dir\Reader;
use Magento\Framework\Module\ModuleListInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Nebula\Component\Api\V1\DefinitionResolverInterface;
use Nebula\Form\Model\Form\RouteConditionEvaluator;
use Nebula\Form\Model\Form\RouteFormMap;

class RouteFormMapTest extends TestCase
{
    /**
     * Build a RouteFormMap whose discovery yields the given form ids and whose
     * resolver returns the given merged definition per id.
     *
     * @param array<string, array<string, mixed>> $definitions form_id => merged definition
     * @param RouteConditionEvaluator|null $evaluator Defaults to one that
     *        accepts every guard, so tests about mapping do not have to care.
     */
    private function createMap(array $definitions, ?RouteConditionEvaluator $evaluator = null): RouteFormMap
    {
        $formIds = array_keys($definitions);

        $moduleList = $this->createStub(ModuleListInterface::class);
        $moduleList->method('getNames')->willReturn(['Nebula_Form']);

        $dirReader = $this->createStub(Reader::class);
        $dirReader->method('getModuleDir')->willReturn('/modules/Core/Form');

        $fileDriver = $this->createStub(File::class);
        $fileDriver->method('isExists')->willReturn(true);
        $fileDriver->method('readDirectory')->willReturn(
            array_map(static fn (string $id): string => $id . '.json', $formIds)
        );

        $resolver = $this->createStub(DefinitionResolverInterface::class);
        $resolver->method('resolve')->willReturnCallback(
            function (string $type, string $id) use ($definitions): array {
                self::assertSame('form', $type);
                return $definitions[$id] ?? [];
            }
        );

        return new RouteFormMap(
            $resolver,
            $dirReader,
            $fileDriver,
            $moduleList,
            $this->createStub(LoggerInterface::class),
            $evaluator ?? $this->evaluatorAccepting()
        );
    }

    /**
     * An evaluator that says yes to every guard.
     */
    private function evaluatorAccepting(): RouteConditionEvaluator
    {
        $evaluator = $this->createMock(RouteConditionEvaluator::class);
        $evaluator->method('matches')->willReturn(true);

        return $evaluator;
    }

    /**
     * An evaluator that says yes only to the guards listed, compared by value.
     *
     * @param list<array<string, mixed>> $satisfied
     */
    private function evaluatorSatisfying(array $satisfied): RouteConditionEvaluator
    {
        $evaluator = $this->createMock(RouteConditionEvaluator::class);
        $evaluator->method('matches')->willReturnCallback(
            static fn (array $conditions): bool => in_array($conditions, $satisfied, false)
        );

        return $evaluator;
    }

    public function testStringRouteMapsToFormWithReplaces(): void
    {
        $map = $this->createMap([
            'cms_block_edit' => [
                'id' => 'cms_block_edit',
                'route' => 'cms_block_edit',
                'replaces' => 'cms_block_form',
            ],
        ]);

        $this->assertSame(
            ['form_id' => 'cms_block_edit', 'replaces' => ['cms_block_form'], 'replaces_class' => []],
            $map->find('cms_block_edit')
        );
    }

    public function testArrayRouteMapsBothFullActionNamesToSameForm(): void
    {
        $map = $this->createMap([
            'product_attribute_edit' => [
                'id' => 'product_attribute_edit',
                'route' => ['catalog_product_attribute_edit', 'catalog_product_attribute_new'],
                'replaces' => 'attribute_edit_tabs',
            ],
        ]);

        $expected = [
            'form_id' => 'product_attribute_edit',
            'replaces' => ['attribute_edit_tabs'],
            'replaces_class' => [],
        ];

        $this->assertSame($expected, $map->find('catalog_product_attribute_edit'));
        $this->assertSame($expected, $map->find('catalog_product_attribute_new'));
    }

    public function testArrayReplacesIsNormalisedToList(): void
    {
        $map = $this->createMap([
            'admin_user_edit' => [
                'id' => 'admin_user_edit',
                'route' => 'adminhtml_user_edit',
                'replaces' => ['adminhtml.user.edit.tabs', 'adminhtml.user.edit', 'adminhtml.user.roles.grid.js'],
            ],
        ]);

        $this->assertSame(
            [
                'form_id' => 'admin_user_edit',
                'replaces' => ['adminhtml.user.edit.tabs', 'adminhtml.user.edit', 'adminhtml.user.roles.grid.js'],
                'replaces_class' => [],
            ],
            $map->find('adminhtml_user_edit')
        );
    }

    public function testArrayReplacesDropsEmptyAndDuplicateEntries(): void
    {
        $map = $this->createMap([
            'tax_rule_edit' => [
                'id' => 'tax_rule_edit',
                'route' => 'tax_rule_edit',
                'replaces' => ['tax-rate-form', '', 'tax-rate-form', 'content.tax_rule_edit'],
            ],
        ]);

        $this->assertSame(
            [
                'form_id' => 'tax_rule_edit',
                'replaces' => ['tax-rate-form', 'content.tax_rule_edit'],
                'replaces_class' => [],
            ],
            $map->find('tax_rule_edit')
        );
    }

    public function testRouteWithoutReplacesYieldsEmptyReplaces(): void
    {
        $map = $this->createMap([
            'store_group_edit' => [
                'id' => 'store_group_edit',
                'route' => 'adminhtml_system_store_editgroup',
            ],
        ]);

        $this->assertSame(
            ['form_id' => 'store_group_edit', 'replaces' => [], 'replaces_class' => []],
            $map->find('adminhtml_system_store_editgroup')
        );
    }

    public function testUnmappedRouteReturnsNull(): void
    {
        $map = $this->createMap([
            'cms_block_edit' => [
                'id' => 'cms_block_edit',
                'route' => 'cms_block_edit',
                'replaces' => 'cms_block_form',
            ],
        ]);

        $this->assertNull($map->find('catalog_product_edit'));
    }

    /**
     * `getFullActionName()` returns the action as the route declared it, so a
     * camelCase action stays camelCase — while the layout handle a definition
     * is written against is lowercased. Matching case-sensitively meant the tax
     * rate import/export page rendered its Nebula form and core's blocks at the
     * same time.
     */
    public function testCamelCaseActionMatchesALowercasedRoute(): void
    {
        $map = $this->createMap([
            'tax_rate_import_export' => [
                'id' => 'tax_rate_import_export',
                'route' => 'tax_rate_importexport',
                'replacesClass' => 'Magento\\TaxImportExport\\Block\\Adminhtml\\Rate\\ImportExport',
            ],
        ]);

        $match = $map->find('tax_rate_importExport');

        $this->assertNotNull($match);
        $this->assertSame('tax_rate_import_export', $match['form_id']);
    }

    public function testRouteDeclaredInMixedCaseIsStillFound(): void
    {
        $map = $this->createMap([
            'tax_rate_import_export' => [
                'id' => 'tax_rate_import_export',
                'route' => 'tax_rate_importExport',
            ],
        ]);

        $this->assertNotNull($map->find('tax_rate_importExport'));
        $this->assertNotNull($map->find('tax_rate_importexport'));
    }

    public function testFormDefinitionWithoutRouteIsSkipped(): void
    {
        $map = $this->createMap([
            'catalog_product_edit_tabs' => [
                'id' => 'catalog_product_edit_tabs',
                // no route key — not a mountable page form
            ],
            'cms_block_edit' => [
                'id' => 'cms_block_edit',
                'route' => 'cms_block_edit',
                'replaces' => 'cms_block_form',
            ],
        ]);

        $this->assertSame(
            [
                'cms_block_edit' => [
                    [
                        'form_id' => 'cms_block_edit',
                        'replaces' => ['cms_block_form'],
                        'replaces_class' => [],
                        'route_when' => [],
                    ],
                ],
            ],
            $map->getMap()
        );
    }

    public function testEmptyStringReplacesNormalisedToEmptyList(): void
    {
        $map = $this->createMap([
            'tax_rule_edit' => [
                'id' => 'tax_rule_edit',
                'route' => 'tax_rule_edit',
                'replaces' => '',
            ],
        ]);

        $this->assertSame(
            ['form_id' => 'tax_rule_edit', 'replaces' => [], 'replaces_class' => []],
            $map->find('tax_rule_edit')
        );
    }

    public function testDotNotationReplacesPassedThroughVerbatim(): void
    {
        $map = $this->createMap([
            'admin_user_edit' => [
                'id' => 'admin_user_edit',
                'route' => 'adminhtml_user_edit',
                'replaces' => 'adminhtml.user.edit.tabs',
            ],
        ]);

        $this->assertSame(
            [
                'form_id' => 'admin_user_edit',
                'replaces' => ['adminhtml.user.edit.tabs'],
                'replaces_class' => [],
            ],
            $map->find('adminhtml_user_edit')
        );
    }

    /**
     * Core's EditWebsite and EditGroup register a store_type and then forward
     * to editStore, so three entity types arrive as one full action name. The
     * guard is the only thing that tells them apart.
     */
    public function testGuardedFormsShareOneRouteAndTheMatchingGuardWins(): void
    {
        $definitions = [
            'store_website_edit' => [
                'id' => 'store_website_edit',
                'route' => 'adminhtml_system_store_editstore',
                'routeWhen' => ['registry' => ['store_type' => 'website']],
            ],
            'store_group_edit' => [
                'id' => 'store_group_edit',
                'route' => 'adminhtml_system_store_editstore',
                'routeWhen' => ['registry' => ['store_type' => 'group']],
            ],
            'store_view_edit' => [
                'id' => 'store_view_edit',
                'route' => 'adminhtml_system_store_editstore',
                'routeWhen' => ['registry' => ['store_type' => 'store']],
            ],
        ];

        foreach (['website' => 'store_website_edit', 'group' => 'store_group_edit', 'store' => 'store_view_edit'] as $type => $expected) {
            $map = $this->createMap(
                $definitions,
                $this->evaluatorSatisfying([['registry' => ['store_type' => $type]]])
            );

            $match = $map->find('adminhtml_system_store_editstore');
            $this->assertNotNull($match, "no form mounted for store_type={$type}");
            $this->assertSame($expected, $match['form_id']);
        }
    }

    public function testARouteWhoseGuardsAllFailMountsNothing(): void
    {
        $map = $this->createMap(
            [
                'store_website_edit' => [
                    'id' => 'store_website_edit',
                    'route' => 'adminhtml_system_store_editstore',
                    'routeWhen' => ['registry' => ['store_type' => 'website']],
                ],
            ],
            $this->evaluatorSatisfying([])
        );

        $this->assertNull($map->find('adminhtml_system_store_editstore'));
    }

    /**
     * An unguarded claim is the route's fallback, not its winner — otherwise
     * discovery order would decide, and that varies by install.
     */
    public function testAGuardedFormIsConsultedBeforeAnUnguardedOne(): void
    {
        $map = $this->createMap(
            [
                'aaa_fallback_edit' => [
                    'id' => 'aaa_fallback_edit',
                    'route' => 'some_route',
                ],
                'zzz_special_edit' => [
                    'id' => 'zzz_special_edit',
                    'route' => 'some_route',
                    'routeWhen' => ['param' => ['mode' => 'special']],
                ],
            ],
            $this->evaluatorAccepting()
        );

        $match = $map->find('some_route');
        $this->assertNotNull($match);
        $this->assertSame('zzz_special_edit', $match['form_id']);
    }

    /**
     * Discovery order is effectively arbitrary, so equally specific guards must
     * not decide the winner by it.
     */
    public function testEquallySpecificGuardsAreOrderedByFormId(): void
    {
        $map = $this->createMap(
            [
                'zzz_edit' => ['id' => 'zzz_edit', 'route' => 'r', 'routeWhen' => ['param' => ['a' => '1']]],
                'aaa_edit' => ['id' => 'aaa_edit', 'route' => 'r', 'routeWhen' => ['param' => ['b' => '1']]],
            ],
            $this->evaluatorAccepting()
        );

        $this->assertSame(['aaa_edit', 'zzz_edit'], array_column($map->getMap()['r'], 'form_id'));
    }

    /**
     * Two definitions guarding a route the same way is still a genuine clash:
     * whichever was discovered first would win, silently.
     */
    public function testIdenticalGuardsOnOneRouteAreRejectedAsAConflict(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())
            ->method('warning')
            ->with($this->stringContains('claimed by multiple forms'));

        $moduleList = $this->createStub(ModuleListInterface::class);
        $moduleList->method('getNames')->willReturn(['Nebula_Form']);
        $dirReader = $this->createStub(Reader::class);
        $dirReader->method('getModuleDir')->willReturn('/modules/Core/Form');
        $fileDriver = $this->createStub(File::class);
        $fileDriver->method('isExists')->willReturn(true);
        $fileDriver->method('readDirectory')->willReturn(['a_edit.json', 'b_edit.json']);
        $resolver = $this->createStub(DefinitionResolverInterface::class);
        $resolver->method('resolve')->willReturnCallback(
            static fn (string $type, string $id): array => [
                'id' => $id,
                'route' => 'r',
                'routeWhen' => ['registry' => ['store_type' => 'website']],
            ]
        );

        $map = new RouteFormMap(
            $resolver,
            $dirReader,
            $fileDriver,
            $moduleList,
            $logger,
            $this->evaluatorAccepting()
        );

        $this->assertCount(1, $map->getMap()['r']);
    }

    /**
     * Key order in JSON is not meaningful, so two definitions writing the same
     * guard in a different order must still collide rather than both register.
     */
    public function testGuardKeyOrderDoesNotChangeGuardIdentity(): void
    {
        $map = $this->createMap([
            'a_edit' => [
                'id' => 'a_edit',
                'route' => 'r',
                'routeWhen' => ['registry' => ['t' => 'x'], 'param' => ['p' => '1']],
            ],
            'b_edit' => [
                'id' => 'b_edit',
                'route' => 'r',
                'routeWhen' => ['param' => ['p' => '1'], 'registry' => ['t' => 'x']],
            ],
        ]);

        $this->assertCount(1, $map->getMap()['r']);
    }

    /**
     * A guard the engine cannot read must not decay into "claims the route
     * outright" — that is the double-render this mechanism exists to prevent.
     */
    public function testAMalformedGuardMountsNowhereRatherThanEverywhere(): void
    {
        $map = $this->createMap(
            [
                'broken_edit' => [
                    'id' => 'broken_edit',
                    'route' => 'r',
                    'routeWhen' => 'store_type=website',
                ],
            ],
            new RouteConditionEvaluator(
                $this->createStub(\Magento\Framework\Registry::class),
                $this->createStub(\Magento\Framework\App\RequestInterface::class)
            )
        );

        $this->assertNull($map->find('r'));
    }

    public function testMapIsMemoisedAcrossCalls(): void
    {
        $resolver = $this->createMock(DefinitionResolverInterface::class);
        $resolver->expects($this->once())
            ->method('resolve')
            ->willReturn(['id' => 'cms_block_edit', 'route' => 'cms_block_edit']);

        $moduleList = $this->createStub(ModuleListInterface::class);
        $moduleList->method('getNames')->willReturn(['Nebula_Form']);

        $dirReader = $this->createStub(Reader::class);
        $dirReader->method('getModuleDir')->willReturn('/modules/Core/Form');

        $fileDriver = $this->createStub(File::class);
        $fileDriver->method('isExists')->willReturn(true);
        $fileDriver->method('readDirectory')->willReturn(['cms_block_edit.json']);

        $map = new RouteFormMap(
            $resolver,
            $dirReader,
            $fileDriver,
            $moduleList,
            $this->createStub(LoggerInterface::class),
            $this->evaluatorAccepting()
        );

        $map->getMap();
        $map->getMap();
        $map->find('cms_block_edit');
    }
}
