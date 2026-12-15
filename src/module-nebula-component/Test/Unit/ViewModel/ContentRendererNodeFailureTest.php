<?php

declare(strict_types=1);

namespace Nebula\Component\Test\Unit\ViewModel;

use Magento\Framework\Escaper;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\LayoutInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Nebula\Component\Model\Component\Definition;
use Nebula\Component\Model\Component\Registry;
use Nebula\Component\Model\ViewModelRegistry;
use Nebula\Component\ViewModel\ContentRenderer;
use RuntimeException;

/**
 * What one broken component costs.
 *
 * Until 2026-08-13 it cost the whole page's content, silently. Each caller owned its own failure
 * boundary and `CategoryHero::html()` wrapped the entire render in
 * `try { … } catch (\Throwable) { return ''; }` — so a single throwing component discarded every
 * other component, returned an empty string, and wrote nothing to any log. A merchant with a
 * configured hero saw the same page as a merchant who never configured one, and no log line
 * distinguished them. Two separate reviews independently called this the worst failure mode in the
 * estate; it had already cost real diagnosis time once.
 *
 * The boundary now lives in the renderer, which is the layer every surface comes through, so no
 * future adapter re-decides it. These tests are the proof, and they are deliberately about
 * BEHAVIOUR AT THE SEAM rather than about the renderer's internals: a sibling survives, something
 * is logged, and the log line is useful enough to act on.
 */
class ContentRendererNodeFailureTest extends TestCase
{
    private const ROOT = '<div class="nebula-root-container max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">';
    private const END = '</div>';

    private LoggerInterface $logger;

    /** @var list<array{message: string, context: array<string, mixed>}> */
    private array $logged = [];

    protected function setUp(): void
    {
        $this->logged = [];

        $logger = $this->createStub(LoggerInterface::class);
        $logger->method('error')->willReturnCallback(
            function (string|\Stringable $message, array $context = []): void {
                $this->logged[] = ['message' => (string) $message, 'context' => $context];
            }
        );

        $this->logger = $logger;
    }

    /**
     * The whole point. Three nodes, the middle one throws, and the outer two still reach the page.
     */
    public function testASiblingThatThrowsDoesNotTakeTheRestOfTheTreeWithIt(): void
    {
        $html = $this->renderer()->renderTree([
            ['type' => 'html', 'uid' => 'a'],
            ['type' => 'explode', 'uid' => 'b'],
            ['type' => 'html', 'uid' => 'c'],
        ]);

        self::assertSame(
            self::ROOT . '<p>html</p>' . self::END . self::ROOT . '<p>html</p>' . self::END,
            $html,
            'A throwing component must cost its own slot and nothing else. This assertion is the '
            . 'entire reason the file exists.'
        );
    }

    /**
     * The first node throwing is the case that used to be indistinguishable from "no content
     * configured", because the outer catch returned '' before anything had been emitted.
     */
    public function testTheFirstNodeThrowingStillLetsEverythingAfterItRender(): void
    {
        $html = $this->renderer()->renderTree([
            ['type' => 'explode', 'uid' => 'a'],
            ['type' => 'html', 'uid' => 'b'],
        ]);

        self::assertSame(self::ROOT . '<p>html</p>' . self::END, $html);
    }

    /**
     * Silence was half the bug. A component that vanishes without a log line is a support ticket
     * that starts from zero information.
     */
    public function testTheFailureIsLoggedWithEnoughToActOn(): void
    {
        $this->renderer()
            ->withContext('category 42 (store 1)')
            ->renderTree([['type' => 'explode', 'uid' => 'node-7']]);

        self::assertCount(1, $this->logged, 'A skipped component must be logged exactly once.');

        [$entry] = $this->logged;

        self::assertStringContainsString('explode', $entry['message'], 'Name the component type.');
        self::assertStringContainsString(
            'category 42 (store 1)',
            $entry['message'],
            'Name what was being rendered — the renderer cannot know it, so the caller supplies it.'
        );

        // Separate fields as well as the interpolated message: a log is grepped by field far more
        // often than it is read, and "every failure of the banner component" is the useful query.
        self::assertSame('explode', $entry['context']['nebula_component'] ?? null);
        self::assertSame('node-7', $entry['context']['nebula_uid'] ?? null);
        self::assertInstanceOf(
            RuntimeException::class,
            $entry['context']['exception'] ?? null,
            'The exception itself must be passed so the handler renders a trace.'
        );
    }

    /**
     * Each broken node is reported. Logging only the first would mean a page with three broken
     * components looked like a page with one.
     */
    public function testEveryBrokenNodeIsReportedSeparately(): void
    {
        $this->renderer()->renderTree([
            ['type' => 'explode', 'uid' => 'a'],
            ['type' => 'html', 'uid' => 'b'],
            ['type' => 'explode', 'uid' => 'c'],
        ]);

        self::assertCount(2, $this->logged);
        self::assertSame(['a', 'c'], array_column(array_column($this->logged, 'context'), 'nebula_uid'));
    }

    /**
     * A healthy render must stay silent, or the log stops being worth reading and the signal this
     * whole change adds is buried in its own noise.
     */
    public function testNothingIsLoggedWhenEveryNodeRenders(): void
    {
        $html = $this->renderer()->renderTree([['type' => 'html', 'uid' => 'a']]);

        self::assertSame(self::ROOT . '<p>html</p>' . self::END, $html);
        self::assertSame([], $this->logged);
    }

    /**
     * On the storefront a broken node leaves nothing behind — an HTML comment is a detail of the
     * implementation leaking to a shopper. In the editor the author needs to know why a component
     * disappeared from the preview, which is the same reasoning that already governs `tagRoot()`
     * when it cannot find a root element.
     */
    public function testEditModeLeavesAMarkerWhereTheStorefrontLeavesNothing(): void
    {
        $html = $this->renderer()->withEditMode(true)->renderTree([['type' => 'explode', 'uid' => 'a']]);

        self::assertStringContainsString('<!-- nebula:', $html);
        self::assertStringContainsString('explode', $html);
    }

    /**
     * The bound the renderer already had must survive the new catch. Depth is tracked as state
     * across a callback the renderer does not control, and a `try` in the wrong place is exactly
     * how that kind of counter gets out of step — leaving later siblings rendering as though they
     * were twenty levels deep, which reads as "content silently truncated".
     */
    public function testAThrowingChildDoesNotStrandTheDepthCounter(): void
    {
        $renderer = $this->renderer();

        $renderer->renderChildren(['children' => [['type' => 'explode', 'uid' => 'x']]]);

        self::assertSame(
            self::ROOT . '<p>html</p>' . self::END,
            $renderer->renderTree([['type' => 'html', 'uid' => 'y']]),
            'The depth counter was left incremented after a child threw, so a later sibling was '
            . 'rendered as if it were nested.'
        );
    }

    /**
     * An escaper that returns what it is given.
     *
     * A bare stub returns '' from escapeHtml(), which would make the edit-mode marker assertion
     * pass or fail for reasons that have nothing to do with the marker.
     */
    private function escaper(): Escaper
    {
        $escaper = $this->createStub(Escaper::class);
        $escaper->method('escapeHtml')->willReturnArgument(0);

        return $escaper;
    }

    /**
     * A renderer whose blocks emit `<p>{type}</p>`, except for the type `explode`, which throws.
     *
     * Driven through a fake layout rather than a mocked ContentRenderer: the boundary being tested
     * is around `renderNode()`, and a test that mocked the thing it is asserting about would pass
     * whatever the real code did.
     */
    private function renderer(): ContentRenderer
    {
        $definition = $this->createStub(Definition::class);
        $definition->method('getTemplate')->willReturn('Some_Module::x.phtml');
        $definition->method('getBlock')->willReturn(null);

        $registry = $this->createStub(Registry::class);
        $registry->method('getDefinition')->willReturn($definition);

        $layout = $this->createStub(LayoutInterface::class);
        $layout->method('createBlock')->willReturnCallback(fn (): Template => new class extends Template {
            /** @phpstan-ignore-next-line constructor deliberately skipped; this block never boots. */
            public function __construct()
            {
            }

            public function toHtml(): string
            {
                $node = $this->getData('node');
                $type = is_array($node) ? (string) ($node['type'] ?? '') : '';

                if ($type === 'explode') {
                    throw new RuntimeException('this component is broken');
                }

                return '<p>' . $type . '</p>';
            }

            public function setTemplate($template): self
            {
                return $this;
            }

            public function assign($key, $value = null): self
            {
                return $this;
            }
        });

        return new ContentRenderer(
            $registry,
            $layout,
            $this->escaper(),
            $this->createStub(ViewModelRegistry::class),
            $this->logger
        );
    }
}
