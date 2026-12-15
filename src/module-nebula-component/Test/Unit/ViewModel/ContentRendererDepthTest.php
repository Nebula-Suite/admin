<?php

declare(strict_types=1);

namespace Nebula\Component\Test\Unit\ViewModel;

use Magento\Framework\Escaper;
use Magento\Framework\View\LayoutInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Nebula\Component\Model\Component\Definition;
use Nebula\Component\Model\Component\Registry;
use Nebula\Component\Model\ViewModelRegistry;
use Nebula\Component\ViewModel\ContentRenderer;

/**
 * The renderer's depth bound.
 *
 * Worth its own file because the recursion is not where it looks. `renderTree()` does not call
 * itself: it renders a node, whose TEMPLATE calls `renderChildren()`, which calls back in. So the
 * depth cannot be a parameter threaded down the call stack — it is state carried across a callback
 * the renderer does not control — and a cycle or a hand-built payload was a stack overflow rather
 * than a slow page. PHP does not survive one of those gracefully.
 *
 * These tests drive the same shape without a layout: a fake block whose toHtml() calls back into
 * `renderChildren()`, exactly as a container template does.
 */
class ContentRendererDepthTest extends TestCase
{
    /** ContentRenderer::MAX_DEPTH. Duplicated deliberately: a test that reads the constant it is
     *  checking cannot notice the constant changing. */
    private const CAP = 20;

    /** Nesting deeper than the cap, so the guard is the thing that stops it rather than the data. */
    private const DEEPER_THAN_THE_CAP = 40;

    /** @var ContentRenderer */
    private ContentRenderer $renderer;

    protected function setUp(): void
    {
        $definition = $this->createMock(Definition::class);
        $definition->method('getTemplate')->willReturn('Some_Module::x.phtml');
        $definition->method('getBlock')->willReturn(null);

        $registry = $this->createMock(Registry::class);
        $registry->method('getDefinition')->willReturn($definition);

        $this->renderer = new ContentRenderer(
            $registry,
            $this->layoutRenderingContainers(),
            $this->createStub(Escaper::class),
            $this->createStub(ViewModelRegistry::class),
            $this->createStub(LoggerInterface::class)
        );
    }

    public function testItStopsInsteadOfExhaustingTheStack(): void
    {
        $html = $this->renderer->renderTree([$this->nest(self::DEEPER_THAN_THE_CAP)]);

        // Pinned to the cap rather than merely "fewer than 40": a loose assertion here would pass
        // just as happily if the bound were 39, which would not save the stack from anything.
        $this->assertSame(
            self::CAP,
            substr_count($html, '<div>'),
            'Rendering did not stop at the documented cap.'
        );
    }

    public function testATreeWithinTheCapIsRenderedWhole(): void
    {
        $html = $this->renderer->renderTree([$this->nest(5)]);

        $this->assertSame(6, substr_count($html, '<div>'), 'A shallow tree lost levels to the guard.');
    }

    /**
     * The depth counter has to come back down, or the FIRST deep branch would leave every later
     * sibling rendering as if it were already at the bottom.
     */
    public function testDepthIsReleasedBetweenSiblings(): void
    {
        $html = $this->renderer->renderTree([$this->nest(5), $this->nest(5)]);

        $this->assertSame(12, substr_count($html, '<div>'), 'The second branch was rendered shallower.');
    }

    /** @return array<string, mixed> */
    private function nest(int $depth): array
    {
        $node = ['uid' => 'leaf', 'type' => 'row', 'data' => [], 'children' => []];

        for ($i = 0; $i < $depth; $i++) {
            $node = ['uid' => 'n' . $i, 'type' => 'row', 'data' => [], 'children' => [$node]];
        }

        return $node;
    }

    /**
     * A layout whose blocks behave like a container template: emit a wrapper, then ask the renderer
     * for the children. This is the callback that makes the recursion indirect.
     */
    private function layoutRenderingContainers(): LayoutInterface
    {
        $layout = $this->createMock(LayoutInterface::class);
        $layout->method('createBlock')->willReturnCallback(
            function (): object {
                return new class ($this) {
                    /** @var array<string, mixed> */
                    private array $data = [];

                    public function __construct(private readonly object $test)
                    {
                    }

                    public function setTemplate(string $template): void
                    {
                    }

                    public function setData(string $key, mixed $value): void
                    {
                        $this->data[$key] = $value;
                    }

                    public function assign(string $key, mixed $value): void
                    {
                    }

                    public function toHtml(): string
                    {
                        /** @var ContentRenderer $renderer */
                        $renderer = $this->data['renderer'];

                        return '<div>' . $renderer->renderChildren($this->data['node']) . '</div>';
                    }
                };
            }
        );

        return $layout;
    }
}
