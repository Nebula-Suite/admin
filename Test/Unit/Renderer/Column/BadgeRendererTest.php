<?php

declare(strict_types=1);

namespace Nebula\Grid\Test\Unit\Renderer\Column;

use Magento\Framework\Escaper;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\LayoutInterface;
use PHPUnit\Framework\TestCase;
use Nebula\Component\Model\PhtmlRenderer;
use Nebula\Grid\Renderer\Column\BadgeRenderer;

class BadgeRendererTest extends TestCase
{
    public function testGetComponentNameAndTemplate(): void
    {
        $renderer = $this->makeRenderer();

        $this->assertSame('nebulaColumn_badge', $renderer->getComponentName());
        $this->assertSame('Nebula_Grid::column/badge.phtml', $renderer->getTemplate());
    }

    public function testToViewDataResolvesKnownOption(): void
    {
        $renderer = $this->makeRenderer();

        $column = ['options' => ['1' => ['label' => 'Active', 'class' => 'success']]];
        $html = $this->invokeToViewData($renderer, $column, 'status', ['status' => 1]);

        $this->assertTrue($html['has_option']);
        $this->assertSame('Active', $html['label']);
        $this->assertSame(BadgeRenderer::BADGE_CLASS_MAP['success'], $html['tw_class']);
    }

    public function testToViewDataFallsBackWhenOptionMissing(): void
    {
        $renderer = $this->makeRenderer();

        $result = $this->invokeToViewData(
            $renderer,
            ['options' => ['1' => ['label' => 'Active']]],
            'status',
            ['status' => '99']
        );

        $this->assertFalse($result['has_option']);
    }

    public function testToViewDataAllowsArbitraryTailwindClass(): void
    {
        $renderer = $this->makeRenderer();

        $result = $this->invokeToViewData(
            $renderer,
            ['options' => ['1' => ['label' => 'Custom', 'class' => 'custom-tone']]],
            'status',
            ['status' => 1]
        );

        $this->assertSame('custom-tone', $result['tw_class']);
    }

    public function testBadgeClassMapContainsCanonicalTones(): void
    {
        foreach (['success', 'error', 'warning', 'info', 'neutral'] as $tone) {
            $this->assertArrayHasKey($tone, BadgeRenderer::BADGE_CLASS_MAP);
        }
    }

    private function makeRenderer(): BadgeRenderer
    {
        return new BadgeRenderer(
            $this->createStub(Escaper::class),
            $this->createStub(UrlInterface::class),
            $this->createStub(LayoutInterface::class),
            new PhtmlRenderer()
        );
    }

    /**
     * @param array<string, mixed> $column
     * @param array<string, mixed> $item
     * @return array<string, mixed>
     */
    private function invokeToViewData(BadgeRenderer $renderer, array $column, string $key, array $item): array
    {
        $reflection = new \ReflectionMethod($renderer, 'toViewData');

        /** @var array<string, mixed> $data */
        $data = $reflection->invoke($renderer, $column, $key, $item);

        return $data;
    }
}
