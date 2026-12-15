<?php

declare(strict_types=1);

namespace Nebula\Grid\Test\Unit\Renderer\Column;

use Magento\Framework\Escaper;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\LayoutInterface;
use PHPUnit\Framework\TestCase;
use Nebula\Component\Model\PhtmlRenderer;
use Nebula\Grid\Renderer\Column\LinkRenderer;

class LinkRendererTest extends TestCase
{
    public function testToViewDataInterpolatesHref(): void
    {
        $renderer = $this->makeRenderer();

        $column = ['href' => '/admin/product/{{entity_id}}/edit'];
        $item = ['entity_id' => 42, 'name' => 'Widget'];

        $result = $this->invokeToViewData($renderer, $column, 'name', $item);

        $this->assertSame('/admin/product/42/edit', $result['href']);
        $this->assertSame('Widget', $result['value']);
    }

    public function testToViewDataFallsBackToHashWhenHrefMissing(): void
    {
        $renderer = $this->makeRenderer();
        $result = $this->invokeToViewData($renderer, [], 'name', ['name' => 'Widget']);

        $this->assertSame('#', $result['href']);
    }

    /**
     * An `href` that names an admin route has to go through the URL builder:
     * an admin URL without its secret key silently redirects to the dashboard,
     * so interpolating alone would produce a link that cannot reach the admin.
     */
    public function testToViewDataBuildsAnAdminUrlForARouteHref(): void
    {
        $urlBuilder = $this->createMock(UrlInterface::class);
        $urlBuilder->expects($this->once())
            ->method('getUrl')
            ->with('adminhtml/history/download/filename/report.csv')
            ->willReturn('https://shop.test/admin/history/download/filename/report.csv/key/abc/');

        $renderer = $this->makeRenderer($urlBuilder);

        $result = $this->invokeToViewData(
            $renderer,
            ['href' => 'adminhtml/history/download/filename/{{imported_file}}'],
            'imported_file',
            ['imported_file' => 'report.csv']
        );

        $this->assertSame('https://shop.test/admin/history/download/filename/report.csv/key/abc/', $result['href']);
    }

    public function testToViewDataLeavesAnAlreadyResolvedHrefAlone(): void
    {
        $urlBuilder = $this->createMock(UrlInterface::class);
        $urlBuilder->expects($this->never())->method('getUrl');
        $renderer = $this->makeRenderer($urlBuilder);

        $hrefs = [
            'absolute path' => '/admin/product/1/edit',
            'absolute url' => 'https://shop.test/thing',
            'protocol relative' => '//shop.test/thing',
            'anchor' => '#section',
        ];

        foreach ($hrefs as $label => $href) {
            $result = $this->invokeToViewData($renderer, ['href' => $href], 'name', ['name' => 'x']);
            $this->assertSame($href, $result['href'], $label);
        }
    }

    public function testGetComponentName(): void
    {
        $this->assertSame('nebulaColumn_link', $this->makeRenderer()->getComponentName());
    }

    private function makeRenderer(?UrlInterface $urlBuilder = null): LinkRenderer
    {
        return new LinkRenderer(
            $this->createStub(Escaper::class),
            $urlBuilder ?? $this->createStub(UrlInterface::class),
            $this->createStub(LayoutInterface::class),
            new PhtmlRenderer()
        );
    }

    /**
     * @param array<string, mixed> $column
     * @param array<string, mixed> $item
     * @return array<string, mixed>
     */
    private function invokeToViewData(LinkRenderer $renderer, array $column, string $key, array $item): array
    {
        $reflection = new \ReflectionMethod($renderer, 'toViewData');

        /** @var array<string, mixed> $data */
        $data = $reflection->invoke($renderer, $column, $key, $item);

        return $data;
    }
}
