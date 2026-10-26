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
 * How a node gets its `data-nebula-uid`, which is the whole of click-to-select in the editor.
 *
 * The old rule was "inject into the first `<tag` in the output", and the first tag is not always the
 * root. A template that opens with an HTML comment tagged whatever came after the comment; content
 * with no element at all was tagged nowhere and said nothing about it. That is reachable rather than
 * theoretical: `html.phtml` emits the author's raw markup with no wrapper, and every legacy page
 * decodes into exactly one `html` node — so "a CMS block holding one line of text" is the failing
 * case, and it is ordinary.
 */
class ContentRendererTaggingTest extends TestCase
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
        ))->withEditMode(true);
    }

    private function render(string $html): string
    {
        return $this->rendererEmitting($html)
            ->renderTree([['uid' => 'c1', 'type' => 'html', 'data' => [], 'children' => []]]);
    }

    public function testTheRootElementIsTagged(): void
    {
        $this->assertStringContainsString('<div data-nebula-uid="c1"', $this->render('<div class="x">hi</div>'));
    }

    public function testLeadingWhitespaceDoesNotMoveTheRoot(): void
    {
        $this->assertStringContainsString('<section data-nebula-uid="c1"', $this->render("\n\n  <section>hi</section>"));
    }

    /**
     * The bug. The uid used to land on the `<b>` inside the comment's shadow, so clicking the
     * heading selected nothing and clicking the bold word selected the whole node.
     */
    public function testACommentBeforeTheRootDoesNotStealTheTag(): void
    {
        $html = $this->render('<!-- authored by hand --><h2>Sale</h2><b>bold</b>');

        $this->assertStringContainsString('<h2 data-nebula-uid="c1"', $html);
        $this->assertStringNotContainsString('<b data-nebula-uid', $html);
    }

    public function testSeveralCommentsAndBlankLinesAreSkippedTogether(): void
    {
        $html = $this->render("<!-- one -->\n<!-- two -->\n  <p>copy</p>");

        $this->assertStringContainsString('<p data-nebula-uid="c1"', $html);
    }

    /**
     * Content with no element at all cannot be tagged by any amount of care, so it is MARKED rather
     * than guessed at: an editor that selects the wrong node on click is worse than one that does
     * not respond, and a developer looking at why can now see the reason in the markup.
     */
    public function testTextWithNoElementIsMarkedRatherThanMisTagged(): void
    {
        $html = $this->render('Just a line of copy.');

        $this->assertStringNotContainsString('data-nebula-uid', $html);
        $this->assertStringContainsString('cannot be selected in the preview', $html);
        $this->assertStringContainsString('Just a line of copy.', $html, 'The content itself must survive.');
    }

    public function testTextBeforeAnElementIsAlsoRefusedRatherThanMisTagged(): void
    {
        // Tagging the <b> here would make clicking the words do nothing and clicking one bold word
        // select the whole node — which is exactly the confusing half-working behaviour to avoid.
        $html = $this->render('Welcome! <b>Sale</b>');

        $this->assertStringNotContainsString('data-nebula-uid', $html);
        $this->assertStringContainsString('cannot be selected in the preview', $html);
    }

    public function testAnUnterminatedCommentDoesNotRunAway(): void
    {
        $html = $this->render('<!-- never closed <div>hi</div>');

        $this->assertStringNotContainsString('data-nebula-uid', $html);
    }

    public function testASelfClosingRootIsTagged(): void
    {
        $this->assertStringContainsString('<img data-nebula-uid="c1"', $this->render('<img src="x.png"/>'));
    }

    public function testHiddenNodesCarryTheirFlagOnTheSameElement(): void
    {
        $renderer = $this->rendererEmitting('<!-- c --><div>hi</div>');
        $html = $renderer->renderTree([
            ['uid' => 'c1', 'type' => 'html', 'data' => [], 'children' => [], 'is_visible' => false],
        ]);

        $this->assertStringContainsString('<div data-nebula-uid="c1" data-nebula-hidden="1"', $html);
    }

    public function testNothingIsTaggedOutsideEditMode(): void
    {
        $definition = $this->createMock(Definition::class);
        $definition->method('getTemplate')->willReturn('Some_Module::x.phtml');
        $definition->method('getBlock')->willReturn(null);

        $registry = $this->createMock(Registry::class);
        $registry->method('getDefinition')->willReturn($definition);

        $block = new class {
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
                return 'Just a line of copy.';
            }
        };

        $layout = $this->createMock(LayoutInterface::class);
        $layout->method('createBlock')->willReturn($block);

        $html = (new ContentRenderer(
            $registry,
            $layout,
            $this->createStub(Escaper::class),
            $this->createStub(ViewModelRegistry::class),
            $this->createStub(LoggerInterface::class)
        ))->renderTree([['uid' => 'c1', 'type' => 'html', 'data' => [], 'children' => []]]);

        // The storefront gets the author's markup and nothing else, no uid and no marker comment.
        $this->assertStringContainsString('Just a line of copy.', $html);
        $this->assertStringNotContainsString('data-nebula', $html);
    }
}
