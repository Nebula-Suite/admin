<?php

declare(strict_types=1);

namespace Nebula\Component\Test\Unit\Model;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Nebula\Component\Model\SnippetViewModelRegistry;

class SnippetViewModelRegistryTest extends TestCase
{
    private ObjectManagerInterface&MockObject $objectManager;

    protected function setUp(): void
    {
        $this->objectManager = $this->createMock(ObjectManagerInterface::class);
    }

    public function testGetResolvesTheBoundClass(): void
    {
        $viewModel = $this->createStub(ArgumentInterface::class);
        $this->objectManager->expects(self::once())
            ->method('get')
            ->with('Vendor\\ViewModel\\Foo')
            ->willReturn($viewModel);

        $registry = new SnippetViewModelRegistry($this->objectManager, [
            'example' => 'Vendor\\ViewModel\\Foo',
        ]);

        self::assertSame($viewModel, $registry->get('example'));
    }

    /**
     * The reason the map holds class names. A binding nobody asks for is never
     * constructed, so a ViewModel whose dependencies belong to a disabled module
     * cannot take down a page that renders some other snippet.
     */
    public function testABindingThatIsNotAskedForIsNeverConstructed(): void
    {
        $this->objectManager->expects(self::never())->method('get');

        $registry = new SnippetViewModelRegistry($this->objectManager, [
            'wanted' => 'Vendor\\ViewModel\\Foo',
            'unwanted' => 'Vendor\\ViewModel\\NeedsADisabledModule',
        ]);

        self::assertTrue($registry->has('unwanted'));
    }

    public function testGetMemoisesSecondLookup(): void
    {
        $this->objectManager->expects(self::once())
            ->method('get')
            ->willReturn($this->createStub(ArgumentInterface::class));

        $registry = new SnippetViewModelRegistry($this->objectManager, [
            'example' => 'Vendor\\ViewModel\\Foo',
        ]);

        $registry->get('example');
        $registry->get('example');
    }

    public function testGetReturnsNullForAnUnboundSnippet(): void
    {
        $registry = new SnippetViewModelRegistry($this->objectManager);

        self::assertNull($registry->get('nothing-here'));
        self::assertFalse($registry->has('nothing-here'));
    }

    public function testAnObjectBindingIsStillHonoured(): void
    {
        $viewModel = $this->createStub(ArgumentInterface::class);
        $this->objectManager->expects(self::never())->method('get');

        $registry = new SnippetViewModelRegistry($this->objectManager, ['example' => $viewModel]);

        self::assertTrue($registry->has('example'));
        self::assertSame($viewModel, $registry->get('example'));
    }

    public function testABindingThatIsNotAViewModelIsRejectedByName(): void
    {
        $this->objectManager->method('get')->willReturn(new \stdClass());

        $registry = new SnippetViewModelRegistry($this->objectManager, [
            'example' => 'Vendor\\Model\\NotAViewModel',
        ]);

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('Vendor\\Model\\NotAViewModel');

        $registry->get('example');
    }
}
