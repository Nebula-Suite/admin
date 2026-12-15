<?php

declare(strict_types=1);

namespace Nebula\ThemeSwitcher\Test\Unit\Plugin;

use Magento\Framework\View\Layout\Generator\Context as GeneratorContext;
use Magento\Framework\View\Layout\Generator\UiComponent as GeneratorUiComponent;
use Magento\Framework\View\Layout\Reader\Context as ReaderContext;
use Magento\Framework\View\Layout\ScheduledStructure;
use PHPUnit\Framework\TestCase;
use Nebula\Component\Model\Definition\Loader;
use Nebula\ThemeSwitcher\Helper\Config;
use Nebula\ThemeSwitcher\Plugin\BridgeUiComponentGenerator;

/**
 * The switcher's stand-in for NebulaUiRemoval's generator plugin.
 *
 * It is swapped in by preference, so on every install carrying the switcher it is the only
 * generator plugin Nebula runs, and in Nebula mode it has to answer exactly what the original
 * answers: drop a scheduled UI Component that Nebula replaces, leave everything else scheduled.
 *
 * Its sibling, the reader plugin, was a hand-copy of the original and silently stopped agreeing
 * with it when the original became selective, which emptied every third-party admin screen for a
 * month. These tests pin this plugin's behaviour so the same copy cannot drift, and they hold
 * whether the plugin carries its own logic or defers to the original.
 */
class BridgeUiComponentGeneratorTest extends TestCase
{
    /** @param list<string> $replaced component names Nebula ships a definition for */
    private function loader(array $replaced): Loader
    {
        $loader = $this->createStub(Loader::class);
        $loader->method('load')->willReturnCallback(
            static fn (string $type, string $name): array
                => in_array($name, $replaced, true) ? ['columns' => []] : []
        );

        return $loader;
    }

    private function config(bool $nebulaActive): Config
    {
        $config = $this->createStub(Config::class);
        $config->method('isNebulaActive')->willReturn($nebulaActive);

        return $config;
    }

    /**
     * @param array<string, array{0: string}> $elements
     * @return array{BridgeUiComponentGenerator, ScheduledStructure, ReaderContext}
     */
    private function generator(array $elements, array $replaced, bool $nebulaActive): array
    {
        $structure = new ScheduledStructure(['scheduledElements' => $elements]);
        $readerContext = $this->createStub(ReaderContext::class);
        $readerContext->method('getScheduledStructure')->willReturn($structure);

        $plugin = new BridgeUiComponentGenerator(
            loader: $this->loader($replaced),
            config: $this->config($nebulaActive)
        );

        return [$plugin, $structure, $readerContext];
    }

    private function process(BridgeUiComponentGenerator $plugin, ReaderContext $readerContext): GeneratorUiComponent
    {
        return $plugin->aroundProcess(
            $this->createStub(GeneratorUiComponent::class),
            fn (): GeneratorUiComponent => $this->createStub(GeneratorUiComponent::class),
            $readerContext,
            $this->createStub(GeneratorContext::class)
        );
    }

    public function testInNebulaModeAReplacedComponentIsDropped(): void
    {
        [$plugin, $structure, $readerContext] = $this->generator(
            ['cms_block_listing' => ['uiComponent'], 'multiblog_post_listing' => ['uiComponent']],
            ['cms_block_listing'],
            true
        );

        $this->process($plugin, $readerContext);

        $this->assertSame(
            ['multiblog_post_listing'],
            array_keys($structure->getElements()),
            'only the component Nebula reimplements is dropped'
        );
    }

    /** Blocks and containers scheduled alongside must survive, whatever they are named. */
    public function testOnlyUiComponentsAreEverDropped(): void
    {
        [$plugin, $structure, $readerContext] = $this->generator(
            ['cms_block_listing' => ['block'], 'page_container' => ['container']],
            ['cms_block_listing', 'page_container'],
            true
        );

        $this->process($plugin, $readerContext);

        $this->assertSame(['cms_block_listing', 'page_container'], array_keys($structure->getElements()));
    }

    /** A legacy theme renders the stock admin, so nothing is dropped, replaced or not. */
    public function testInLegacyModeNothingIsDropped(): void
    {
        [$plugin, $structure, $readerContext] = $this->generator(
            ['cms_block_listing' => ['uiComponent'], 'multiblog_post_listing' => ['uiComponent']],
            ['cms_block_listing'],
            false
        );

        $this->process($plugin, $readerContext);

        $this->assertSame(['cms_block_listing', 'multiblog_post_listing'], array_keys($structure->getElements()));
    }

    public function testTheGeneratorAlwaysProceeds(): void
    {
        [$plugin, , $readerContext] = $this->generator(['cms_block_listing' => ['uiComponent']], ['cms_block_listing'], true);
        $expected = $this->createStub(GeneratorUiComponent::class);

        $result = $plugin->aroundProcess(
            $this->createStub(GeneratorUiComponent::class),
            static fn (): GeneratorUiComponent => $expected,
            $readerContext,
            $this->createStub(GeneratorContext::class)
        );

        $this->assertSame($expected, $result);
    }
}
