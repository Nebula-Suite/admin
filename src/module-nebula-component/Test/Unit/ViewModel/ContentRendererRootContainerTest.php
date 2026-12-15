<?php

declare(strict_types=1);

namespace Nebula\Component\Test\Unit\ViewModel;

use Magento\Framework\Escaper;
use Magento\Framework\View\LayoutInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Nebula\Component\Model\Component\Definition;
use Nebula\Component\Model\Component\Registry;
use Nebula\Component\Model\ViewModelRegistry;
use Nebula\Component\ViewModel\ContentRenderer;

/**
 * Root nodes that have no width of their own (html, text, heading) are wrapped in the page container
 * to line up with the rows around it. Rows and full-bleed components such as a banner are not.
 */
class ContentRendererRootContainerTest extends TestCase
{
    private function rendererEmitting(string $html): ContentRenderer
    {
        $definition = $this->createMock(Definition::class);
        $definition->method('getTemplate')->willReturn('Some_Module::x.phtml');
        $definition->method('getBlock')->willReturn(null);

        $registry = $this->createMock(Registry::class);
        $registry->method('getDefinition')->willReturn($definition);

        $block = new class ($html) {
            public function __construct(private readonly string $html)
            {
            }

            public function setTemplate(string $template): void
            {
            }

            public function setData(string $key, mixed $value): void
            {
            }

            public function assign(string $key, mixed $value): void
            {
            }

            public function toHtml(): string
            {
                return $this->html;
            }
        };

        $layout = $this->createMock(LayoutInterface::class);
        $layout->method('createBlock')->willReturn($block);

        return (new ContentRenderer(
            $registry,
            $layout,
            $this->createStub(Escaper::class),
            $this->createStub(ViewModelRegistry::class),
            $this->createStub(LoggerInterface::class)
        ))->withEditMode(false);
    }

    public function testARootNodeWithoutItsOwnContainerIsWrapped(): void
    {
        $html = $this->rendererEmitting('<p>hi</p>')
            ->renderTree([['uid' => 'c1', 'type' => 'html', 'data' => []]]);

        $this->assertSame('<div class="nebula-root-container max-w-7xl mx-auto px-4 sm:px-6 lg:px-8"><p>hi</p></div>', $html);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function widthlessRootTypes(): array
    {
        return ['html' => ['html'], 'text' => ['text'], 'heading' => ['heading']];
    }

    #[DataProvider('widthlessRootTypes')]
    public function testEachWidthlessRootTypeIsWrapped(string $type): void
    {
        $html = $this->rendererEmitting('<p>hi</p>')
            ->renderTree([['uid' => 'c1', 'type' => $type, 'data' => []]]);

        $this->assertStringStartsWith('<div class="nebula-root-container ', $html);
    }

    public function testARootBannerStaysFullBleed(): void
    {
        $html = $this->rendererEmitting('<section class="nebula-banner w-full"></section>')
            ->renderTree([['uid' => 'c1', 'type' => 'banner', 'data' => []]]);

        $this->assertSame('<section class="nebula-banner w-full"></section>', $html);
    }

    public function testARootRowIsLeftToItsOwnContainer(): void
    {
        $html = $this->rendererEmitting('<div class="nebula-row"></div>')
            ->renderTree([['uid' => 'c1', 'type' => 'row', 'data' => []]]);

        $this->assertSame('<div class="nebula-row"></div>', $html);
    }

    public function testAnEmptyRootNodeLeavesNoEmptyContainer(): void
    {
        $html = $this->rendererEmitting(' ')->renderTree([['uid' => 'c1', 'type' => 'html', 'data' => []]]);

        $this->assertStringNotContainsString('<div', $html);
    }

    public function testTheUidStaysOnTheNodeRootInsideTheWrapper(): void
    {
        $html = $this->rendererEmitting('<section>hi</section>')
            ->withEditMode(true)
            ->renderTree([['uid' => 'c1', 'type' => 'html', 'data' => []]]);

        $this->assertStringContainsString('"><section data-nebula-uid="c1">', $html);
    }
}
