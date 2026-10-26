<?php

declare(strict_types=1);

namespace Nebula\Form\Test\Unit\Plugin;

use Magento\Framework\App\Request\Http;
use Magento\Framework\View\Layout\LayoutCacheKeyInterface;
use Magento\Framework\View\Layout\ProcessorInterface;
use PHPUnit\Framework\TestCase;
use Nebula\Form\Block\Form;
use Nebula\Form\Model\Form\RouteFormMap;
use Nebula\Form\Plugin\InjectFormLayout;

class InjectFormLayoutTest extends TestCase
{
    private InjectFormLayout $plugin;

    protected function setUp(): void
    {
        $this->plugin = new InjectFormLayout(
            $this->createStub(Http::class),
            $this->createStub(RouteFormMap::class),
            $this->createStub(LayoutCacheKeyInterface::class)
        );
    }

    /**
     * Invoke the private buildUpdateXml() via reflection — the generated XML
     * string is the load-bearing output of the plugin and worth asserting.
     *
     * @param array<int, string> $replaces
     */
    private function buildUpdateXml(string $formId, array $replaces): string
    {
        $method = new \ReflectionMethod(InjectFormLayout::class, 'buildUpdateXml');

        return (string) $method->invoke($this->plugin, $formId, $replaces);
    }

    public function testSingleReplacesEmitsOneRemoveLine(): void
    {
        $xml = $this->buildUpdateXml('cms_block_edit', ['cms_block_form']);

        $this->assertSame(
            '<referenceContainer name="page.main.actions" remove="true"/>'
            . '<referenceBlock name="cms_block_form" remove="true"/>'
            . '<referenceContainer name="content">'
            . '<block class="' . Form::class . '" name="nebula.cms_block_edit">'
            . '<arguments>'
            . '<argument name="form_id" xsi:type="string">cms_block_edit</argument>'
            . '</arguments>'
            . '</block>'
            . '</referenceContainer>',
            $xml
        );
    }

    public function testMultipleReplacesEmitsOneRemoveLinePerEntry(): void
    {
        $xml = $this->buildUpdateXml(
            'admin_user_edit',
            ['adminhtml.user.edit.tabs', 'adminhtml.user.edit', 'adminhtml.user.roles.grid.js']
        );

        $this->assertSame(
            '<referenceContainer name="page.main.actions" remove="true"/>'
            . '<referenceBlock name="adminhtml.user.edit.tabs" remove="true"/>'
            . '<referenceBlock name="adminhtml.user.edit" remove="true"/>'
            . '<referenceBlock name="adminhtml.user.roles.grid.js" remove="true"/>'
            . '<referenceContainer name="content">'
            . '<block class="' . Form::class . '" name="nebula.admin_user_edit">'
            . '<arguments>'
            . '<argument name="form_id" xsi:type="string">admin_user_edit</argument>'
            . '</arguments>'
            . '</block>'
            . '</referenceContainer>',
            $xml
        );

        // 3 explicit block removes + the always-appended page.main.actions remove.
        $this->assertSame(4, substr_count($xml, 'remove="true"'));
    }

    public function testNoReplacesEmitsNoRemoveLines(): void
    {
        $xml = $this->buildUpdateXml('store_group_edit', []);

        // No explicit block removes, but the default page actions container is
        // always hidden so the Nebula form can render its own action bar.
        $this->assertStringNotContainsString('referenceBlock', $xml);
        $this->assertSame(
            '<referenceContainer name="page.main.actions" remove="true"/>'
            . '<referenceContainer name="content">'
            . '<block class="' . Form::class . '" name="nebula.store_group_edit">'
            . '<arguments>'
            . '<argument name="form_id" xsi:type="string">store_group_edit</argument>'
            . '</arguments>'
            . '</block>'
            . '</referenceContainer>',
            $xml
        );
    }

    public function testReplacesAndFormIdAreXmlEscaped(): void
    {
        $xml = $this->buildUpdateXml('form&id', ['block"name']);

        $this->assertStringContainsString('<referenceBlock name="block&quot;name" remove="true"/>', $xml);
        $this->assertStringContainsString('name="nebula.form&amp;id"', $xml);
        $this->assertStringContainsString('xsi:type="string">form&amp;id</argument>', $xml);
    }

    /**
     * Build a plugin whose map answers with the given match, and run afterLoad.
     *
     * @param array{form_id: string, replaces: array<int, string>}|null $match
     */
    private function runAfterLoad(?array $match, LayoutCacheKeyInterface $cacheKey, int $times = 1): void
    {
        $map = $this->createStub(RouteFormMap::class);
        $map->method('find')->willReturn($match);

        $request = $this->createStub(Http::class);
        $request->method('getFullActionName')->willReturn('adminhtml_system_store_editstore');

        $plugin = new InjectFormLayout($request, $map, $cacheKey);
        $processor = $this->createStub(ProcessorInterface::class);

        for ($i = 0; $i < $times; $i++) {
            $plugin->afterLoad($processor, $processor);
        }
    }

    /**
     * The layout structure cache is keyed on the handles alone. Three store
     * forms share `adminhtml_system_store_editstore`, so without a key naming
     * the form that was chosen, the first entity type rendered would be served
     * from cache to the other two.
     */
    public function testMatchedRouteAddsTheFormIdToTheLayoutCacheKey(): void
    {
        $cacheKey = $this->createMock(LayoutCacheKeyInterface::class);
        $cacheKey->expects($this->once())
            ->method('addCacheKeys')
            ->with('nebula_form_store_website_edit');

        $this->runAfterLoad(
            ['form_id' => 'store_website_edit', 'replaces' => [], 'replaces_class' => []],
            $cacheKey
        );
    }

    public function testUnmatchedRouteLeavesTheLayoutCacheKeyAlone(): void
    {
        $cacheKey = $this->createMock(LayoutCacheKeyInterface::class);
        $cacheKey->expects($this->never())->method('addCacheKeys');

        $this->runAfterLoad(null, $cacheKey);
    }

    /**
     * `CacheKey::addCacheKeys()` appends without deduping and `load()` can run
     * twice per request, so adding the key twice would move the cache id
     * between the two runs and neither would ever hit.
     */
    public function testCacheKeyIsAddedOncePerRequestEvenWhenLoadRunsTwice(): void
    {
        $cacheKey = $this->createMock(LayoutCacheKeyInterface::class);
        $cacheKey->expects($this->once())->method('addCacheKeys');

        $this->runAfterLoad(
            ['form_id' => 'store_view_edit', 'replaces' => [], 'replaces_class' => []],
            $cacheKey,
            3
        );
    }
}
