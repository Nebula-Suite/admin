<?php

declare(strict_types=1);

namespace Nebula\Form\Test\Unit\Plugin;

use Magento\Backend\Block\Widget;
use Magento\Framework\App\Request\Http;
use Magento\Framework\View\Element\Text;
use Magento\Framework\View\Layout;
use PHPUnit\Framework\TestCase;
use Nebula\Component\Api\V1\DefinitionResolverInterface;
use Nebula\Form\Model\Form\RouteFormMap;
use Nebula\Form\Plugin\SuppressReplacedBlockClass;

class SuppressReplacedBlockClassTest extends TestCase
{
    /**
     * @param array{form_id: string, replaces: array<int, string>, replaces_class: array<int, string>}|null $match
     */
    private function plugin(
        ?array $match,
        string $action = 'a_b_c',
        array $definition = []
    ): SuppressReplacedBlockClass {
        // The concrete request, not RequestInterface: getFullActionName lives on
        // Http, and the plugin only sees it because DI supplies that at runtime.
        $request = $this->createStub(Http::class);
        $request->method('getFullActionName')->willReturn($action);

        $map = $this->createStub(RouteFormMap::class);
        $map->method('find')->willReturn($match);

        $resolver = $this->createStub(DefinitionResolverInterface::class);
        $resolver->method('resolve')->willReturn($definition);

        return new SuppressReplacedBlockClass($request, $map, $resolver);
    }

    /**
     * Records what $proceed was asked to build, which is the whole point of the
     * plugin: the substitution happens before construction, not at render.
     *
     * @param array<int, string> $calls
     */
    private function proceed(array &$calls): callable
    {
        return static function (string $type, string $name = '', array $arguments = []) use (&$calls): object {
            $calls[] = $type;

            return new \stdClass();
        };
    }

    /**
     * As {@see proceed()}, but records the arguments the block was built with.
     *
     * @param array<string, mixed> $captured
     */
    private function proceedCapturingArguments(array &$captured): callable
    {
        return static function (string $type, string $name = '', array $arguments = []) use (&$captured): object {
            $captured = $arguments;

            return new \stdClass();
        };
    }

    /**
     * URL rewrite titles its page from the block it just built, so a bare Text
     * substitute left the browser tab reading "/ Magento Admin".
     */
    public function testTheSubstituteCarriesTheDefinitionTitleAsHeaderText(): void
    {
        $captured = [];
        $plugin = $this->plugin(
            [
                'form_id' => 'url_rewrite_edit',
                'replaces' => [],
                'replaces_class' => [\Magento\UrlRewrite\Block\Edit::class],
            ],
            'adminhtml_url_rewrite_edit',
            ['settings' => ['title' => 'URL Rewrite']]
        );

        $plugin->aroundCreateBlock(
            $this->createStub(Layout::class),
            $this->proceedCapturingArguments($captured),
            \Magento\UrlRewrite\Block\Edit::class,
            '',
            ['data' => ['url_rewrite' => 'the record']]
        );

        $this->assertSame('URL Rewrite', (string) $captured['data']['header_text']);
        // The caller's own data survives — some controllers seed the block with
        // the record and would otherwise get it back empty.
        $this->assertSame('the record', $captured['data']['url_rewrite']);
    }

    public function testADefinitionWithNoTitleLeavesTheArgumentsAlone(): void
    {
        $captured = [];
        $plugin = $this->plugin(
            [
                'form_id' => 'url_rewrite_edit',
                'replaces' => [],
                'replaces_class' => [\Magento\UrlRewrite\Block\Edit::class],
            ],
            'adminhtml_url_rewrite_edit',
            []
        );

        $plugin->aroundCreateBlock(
            $this->createStub(Layout::class),
            $this->proceedCapturingArguments($captured),
            \Magento\UrlRewrite\Block\Edit::class,
            '',
            ['data' => ['url_rewrite' => 'the record']]
        );

        $this->assertSame(['data' => ['url_rewrite' => 'the record']], $captured);
    }

    public function testANamedReplacedClassIsSubstitutedBeforeItIsBuilt(): void
    {
        $calls = [];
        $plugin = $this->plugin([
            'form_id' => 'design_schedule_edit',
            'replaces' => [],
            'replaces_class' => [\Magento\Backend\Block\System\Design\Edit::class],
        ]);

        $plugin->aroundCreateBlock(
            $this->createStub(Layout::class),
            $this->proceed($calls),
            \Magento\Backend\Block\System\Design\Edit::class
        );

        $this->assertSame([Text::class], $calls);
    }

    public function testASubclassOfAReplacedClassIsAlsoSubstituted(): void
    {
        $calls = [];
        $plugin = $this->plugin([
            'form_id' => 'design_schedule_edit',
            'replaces' => [],
            'replaces_class' => [Widget::class],
        ]);

        $plugin->aroundCreateBlock(
            $this->createStub(Layout::class),
            $this->proceed($calls),
            \Magento\Backend\Block\System\Design\Edit::class
        );

        $this->assertSame([Text::class], $calls);
    }

    public function testALeadingBackslashOnEitherSideStillMatches(): void
    {
        $calls = [];
        $plugin = $this->plugin([
            'form_id' => 'design_schedule_edit',
            'replaces' => [],
            'replaces_class' => ['\\Magento\\Backend\\Block\\System\\Design\\Edit'],
        ]);

        $plugin->aroundCreateBlock(
            $this->createStub(Layout::class),
            $this->proceed($calls),
            '\\Magento\\Backend\\Block\\System\\Design\\Edit'
        );

        $this->assertSame([Text::class], $calls);
    }

    public function testEveryOtherBlockOnTheSameRouteIsBuiltAsAsked(): void
    {
        $calls = [];
        $plugin = $this->plugin([
            'form_id' => 'design_schedule_edit',
            'replaces' => [],
            'replaces_class' => [\Magento\Backend\Block\System\Design\Edit::class],
        ]);

        $plugin->aroundCreateBlock(
            $this->createStub(Layout::class),
            $this->proceed($calls),
            \Magento\Framework\View\Element\Template::class
        );

        $this->assertSame([\Magento\Framework\View\Element\Template::class], $calls);
    }

    public function testNothingIsSubstitutedOnARouteNoDefinitionClaims(): void
    {
        $calls = [];
        $plugin = $this->plugin(null);

        $plugin->aroundCreateBlock(
            $this->createStub(Layout::class),
            $this->proceed($calls),
            \Magento\Backend\Block\System\Design\Edit::class
        );

        $this->assertSame([\Magento\Backend\Block\System\Design\Edit::class], $calls);
    }

    /**
     * A claimed route that names no classes must not become a blanket ban on
     * building blocks — every converted page except design schedule is in that
     * state, and they all still create blocks of their own.
     */
    public function testAClaimedRouteWithNoReplacesClassBuildsEverything(): void
    {
        $calls = [];
        $plugin = $this->plugin([
            'form_id' => 'cms_block_edit',
            'replaces' => ['cms_block_form'],
            'replaces_class' => [],
        ]);

        $plugin->aroundCreateBlock(
            $this->createStub(Layout::class),
            $this->proceed($calls),
            \Magento\Backend\Block\System\Design\Edit::class
        );

        $this->assertSame([\Magento\Backend\Block\System\Design\Edit::class], $calls);
    }
}
