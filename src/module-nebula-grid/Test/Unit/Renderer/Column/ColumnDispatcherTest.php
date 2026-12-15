<?php

declare(strict_types=1);

namespace Nebula\Grid\Test\Unit\Renderer\Column;

use PHPUnit\Framework\TestCase;
use Nebula\Component\Api\V1\ColumnRendererInterface;
use Nebula\Component\Model\RendererPool;
use Nebula\Grid\Renderer\Column\ColumnDispatcher;
use Nebula\Grid\Renderer\Column\SnippetRenderer;
use Nebula\Grid\Renderer\Column\TemplateRenderer;

class ColumnDispatcherTest extends TestCase
{
    public function testDispatchesToSnippetRendererWhenRendererStartsWithSnippet(): void
    {
        $snippet = $this->createMock(SnippetRenderer::class);
        $snippet->expects($this->once())->method('render')->willReturn('<snippet-html/>');

        $dispatcher = new ColumnDispatcher(
            new RendererPool([], []),
            $snippet,
            $this->createStub(TemplateRenderer::class)
        );

        $result = $dispatcher->render(['renderer' => 'snippet.status_badge'], 'status', []);
        $this->assertSame('<snippet-html/>', $result);
    }

    public function testDispatchesToTemplateRendererWhenTemplateKeyPresent(): void
    {
        $template = $this->createMock(TemplateRenderer::class);
        $template->expects($this->once())->method('render')->willReturn('<tpl/>');

        $dispatcher = new ColumnDispatcher(
            new RendererPool([], []),
            $this->createStub(SnippetRenderer::class),
            $template
        );

        $result = $dispatcher->render(['template' => 'Vendor_Mod::foo.phtml'], 'x', []);
        $this->assertSame('<tpl/>', $result);
    }

    public function testDispatchesToTemplateRendererWhenRendererContainsDoubleColon(): void
    {
        $template = $this->createMock(TemplateRenderer::class);
        $template->expects($this->once())->method('render')->willReturn('<tpl/>');

        $dispatcher = new ColumnDispatcher(
            new RendererPool([], []),
            $this->createStub(SnippetRenderer::class),
            $template
        );

        $dispatcher->render(['renderer' => 'Vendor_Mod::col/foo.phtml'], 'x', []);
    }

    public function testFallsBackToTypeRendererFromRendererPool(): void
    {
        $fallback = $this->createMock(ColumnRendererInterface::class);
        $fallback->expects($this->once())->method('render')->willReturn('typed');

        $dispatcher = new ColumnDispatcher(
            new RendererPool([], ['price' => $fallback]),
            $this->createStub(SnippetRenderer::class),
            $this->createStub(TemplateRenderer::class)
        );

        $this->assertSame('typed', $dispatcher->render(['type' => 'price'], 'p', []));
    }

    public function testDefaultsToTextTypeWhenColumnHasNoType(): void
    {
        $fallback = $this->createStub(ColumnRendererInterface::class);
        $fallback->method('render')->willReturn('text!');

        $dispatcher = new ColumnDispatcher(
            new RendererPool([], [], $fallback),
            $this->createStub(SnippetRenderer::class),
            $this->createStub(TemplateRenderer::class)
        );

        $this->assertSame('text!', $dispatcher->render([], 'x', []));
    }

    /**
     * A renderer that records the $item it was handed, so the test can assert
     * what value ended up under the column key.
     */
    private function capturingRenderer(): ColumnRendererInterface
    {
        return new class implements ColumnRendererInterface {
            /** @var array<string, mixed> */
            public array $item = [];
            public function render(array $column, string $key, array $item): string
            {
                $this->item = $item;
                return '';
            }
            public function getComponentName(): string
            {
                return 'test';
            }
            public function getTemplate(): string
            {
                return '';
            }
        };
    }

    private function dispatcherFor(ColumnRendererInterface $capture): ColumnDispatcher
    {
        return new ColumnDispatcher(
            new RendererPool([], ['text' => $capture]),
            $this->createStub(SnippetRenderer::class),
            $this->createStub(TemplateRenderer::class)
        );
    }

    public function testIndexRemapsCellValueUnderColumnKey(): void
    {
        $capture = $this->capturingRenderer();

        // Column key `status` is backed by DB field `status_id`; the renderer
        // must see the status_id value under the `status` key.
        $this->dispatcherFor($capture)->render(
            ['type' => 'text', 'index' => 'status_id'],
            'status',
            ['status_id' => 2, 'status' => 'ignore-me']
        );

        $this->assertSame(2, $capture->item['status']);
    }

    public function testIndexRemapIsSkippedWhenIndexEqualsKey(): void
    {
        $capture = $this->capturingRenderer();

        $this->dispatcherFor($capture)->render(['type' => 'text', 'index' => 'title'], 'title', ['title' => 'Hello']);

        $this->assertSame('Hello', $capture->item['title']);
    }

    public function testIndexRemapIsSkippedWhenIndexFieldAbsent(): void
    {
        $capture = $this->capturingRenderer();

        // The declared index field is not in the row: leave the key value as-is
        // rather than blanking it.
        $this->dispatcherFor($capture)->render(
            ['type' => 'text', 'index' => 'not_in_row'],
            'name',
            ['name' => 'Fallback']
        );

        $this->assertSame('Fallback', $capture->item['name']);
    }

    public function testEmptyTextReplacesABlankValueBeforeTheRendererSeesIt(): void
    {
        $capture = $this->capturingRenderer();
        $this->dispatcherFor($capture)->render(
            ['type' => 'text', 'emptyText' => 'Guest'],
            'firstname',
            ['firstname' => null]
        );

        $this->assertSame('Guest', $capture->item['firstname']);
    }

    public function testEmptyTextAppliesWhenTheKeyIsAbsentFromTheRow(): void
    {
        $capture = $this->capturingRenderer();
        $this->dispatcherFor($capture)->render(['type' => 'text', 'emptyText' => 'Guest'], 'firstname', []);

        $this->assertSame('Guest', $capture->item['firstname']);
    }

    public function testEmptyTextLeavesARealValueAlone(): void
    {
        $capture = $this->capturingRenderer();
        $this->dispatcherFor($capture)->render(
            ['type' => 'text', 'emptyText' => 'Guest'],
            'firstname',
            ['firstname' => 'Ruud']
        );

        $this->assertSame('Ruud', $capture->item['firstname']);
    }

    public function testEmptyTextLeavesAZeroAlone(): void
    {
        // "0" is a value, not an absence; substituting it would hide real data.
        $capture = $this->capturingRenderer();
        $this->dispatcherFor($capture)->render(
            ['type' => 'text', 'emptyText' => 'Guest'],
            'qty',
            ['qty' => '0']
        );

        $this->assertSame('0', $capture->item['qty']);
    }

    public function testBooleanValuesAreNormalizedToStringDigits(): void
    {
        $capture = $this->capturingRenderer();
        $this->dispatcherFor($capture)->render(['type' => 'text'], 'flag', ['flag' => false]);
        $this->assertSame('0', $capture->item['flag']);

        $capture2 = $this->capturingRenderer();
        $this->dispatcherFor($capture2)->render(['type' => 'text'], 'flag', ['flag' => true]);
        $this->assertSame('1', $capture2->item['flag']);
    }
}
