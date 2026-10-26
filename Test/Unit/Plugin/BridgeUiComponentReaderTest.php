<?php

declare(strict_types=1);

namespace Nebula\ThemeSwitcher\Test\Unit\Plugin;

use Magento\Framework\View\Layout\Element;
use Magento\Framework\View\Layout\Reader\Context as ReaderContext;
use Magento\Framework\View\Layout\Reader\UiComponent as ReaderUiComponent;
use PHPUnit\Framework\TestCase;
use Nebula\Component\Model\Definition\Loader;
use Nebula\ThemeSwitcher\Helper\Config;
use Nebula\ThemeSwitcher\Plugin\BridgeUiComponentReader;

/**
 * The switcher's stand-in for NebulaUiRemoval's reader plugin.
 *
 * `etc/adminhtml/di.xml` swaps it in by preference, so on every install that has the switcher it
 * is the only UI Component reader plugin Nebula runs. In Nebula mode it therefore has to answer
 * exactly what the original answers: skip a component Nebula replaces, read everything else.
 *
 * It used to skip every component. The original became selective on 2026-05-31; this copy came in
 * with the switcher on 2026-08-11 still written against the older kill-all version, and from then
 * on every admin screen Nebula does not reimplement rendered an empty content area — third-party
 * grids and forms, and the UI Bridge further down the same plugin chain, which never got called.
 */
class BridgeUiComponentReaderTest extends TestCase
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
     * Run the plugin for one `<uiComponent>` and report whether core's reader was reached.
     */
    private function isRead(BridgeUiComponentReader $plugin, string $componentName): bool
    {
        $called = false;
        $subject = $this->createStub(ReaderUiComponent::class);

        $result = $plugin->aroundInterpret(
            $subject,
            static function () use (&$called): void {
                $called = true;
            },
            $this->createStub(ReaderContext::class),
            new Element(sprintf('<uiComponent name="%s"/>', $componentName))
        );

        $this->assertSame($subject, $result, 'the reader chain expects the subject back');

        return $called;
    }

    public function testInNebulaModeAComponentNebulaDoesNotReplaceIsReadNormally(): void
    {
        $plugin = new BridgeUiComponentReader($this->config(true), $this->loader(['cms_block_listing']));

        $this->assertTrue(
            $this->isRead($plugin, 'multiblog_post_listing'),
            'a component with no Nebula definition must still be read, or its admin screen renders empty'
        );
    }

    public function testInNebulaModeAReplacedComponentIsNotRead(): void
    {
        $plugin = new BridgeUiComponentReader($this->config(true), $this->loader(['cms_block_listing']));

        $this->assertFalse(
            $this->isRead($plugin, 'cms_block_listing'),
            'a component Nebula replaces must not be scheduled underneath the Nebula grid'
        );
    }

    public function testInLegacyModeEveryComponentIsReadIncludingReplacedOnes(): void
    {
        $plugin = new BridgeUiComponentReader($this->config(false), $this->loader(['cms_block_listing']));

        $this->assertTrue($this->isRead($plugin, 'cms_block_listing'), 'a legacy theme renders the stock component');
        $this->assertTrue($this->isRead($plugin, 'multiblog_post_listing'));
    }
}
