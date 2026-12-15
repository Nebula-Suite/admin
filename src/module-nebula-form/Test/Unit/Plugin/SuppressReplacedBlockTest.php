<?php

declare(strict_types=1);

namespace Nebula\Form\Test\Unit\Plugin;

use Magento\Backend\Block\Widget;
use Magento\Framework\App\Request\Http;
use PHPUnit\Framework\TestCase;
use Nebula\Form\Model\Form\RouteFormMap;
use Nebula\Form\Plugin\SuppressReplacedBlock;

class SuppressReplacedBlockTest extends TestCase
{
    /**
     * @param array{form_id: string, replaces: array<int, string>}|null $match
     */
    private function plugin(?array $match, string $action = 'a_b_c'): SuppressReplacedBlock
    {
        // The concrete request, not RequestInterface: getFullActionName lives on
        // Http, and the plugin only sees it because DI supplies that at runtime.
        $request = $this->createStub(Http::class);
        $request->method('getFullActionName')->willReturn($action);

        $map = $this->createStub(RouteFormMap::class);
        $map->method('find')->willReturn($match);

        return new SuppressReplacedBlock($request, $map);
    }

    private function block(string $name): Widget
    {
        $block = $this->createMock(Widget::class);
        $block->method('getNameInLayout')->willReturn($name);

        return $block;
    }

    public function testNamedBlockIsSuppressedOnAClaimedRoute(): void
    {
        $plugin = $this->plugin(['form_id' => 'email_template_edit', 'replaces' => ['template_edit']]);

        $this->assertSame(
            '',
            $plugin->aroundToHtml($this->block('template_edit'), static fn (): string => 'legacy markup')
        );
    }

    public function testOtherBlocksOnTheSameRouteStillRender(): void
    {
        $plugin = $this->plugin(['form_id' => 'email_template_edit', 'replaces' => ['template_edit']]);

        $this->assertSame(
            'sidebar markup',
            $plugin->aroundToHtml($this->block('some.other.block'), static fn (): string => 'sidebar markup')
        );
    }

    public function testNothingIsSuppressedOnARouteNoDefinitionClaims(): void
    {
        $plugin = $this->plugin(null);

        $this->assertSame(
            'legacy markup',
            $plugin->aroundToHtml($this->block('template_edit'), static fn (): string => 'legacy markup')
        );
    }

    /**
     * Anonymous blocks are the case this plugin cannot help with: URL rewrite
     * builds its edit blocks with an empty name, so there is nothing to match.
     * They are handled a step earlier by SuppressReplacedBlockClass and the
     * `replacesClass` key; this test pins the boundary between the two.
     */
    public function testAnAnonymousBlockIsLeftAlone(): void
    {
        $plugin = $this->plugin(['form_id' => 'url_rewrite_edit', 'replaces' => ['']]);

        $this->assertSame(
            'legacy markup',
            $plugin->aroundToHtml($this->block(''), static fn (): string => 'legacy markup')
        );
    }
}
