<?php

declare(strict_types=1);

namespace Nebula\Component\Test\Unit\ViewModel;

use Magento\Framework\App\State;
use Magento\Framework\Data\Form\FormKey;
use PHPUnit\Framework\TestCase;
use Nebula\Component\Model\Diagnostics\InertNoticePreference;
use Nebula\Component\ViewModel\Root;
use Magento\Framework\UrlInterface;
use Nebula\Component\Model\Css\ProjectStylesheet;
use Nebula\Component\Model\ModuleStylesheets;
use Nebula\Skin\Model\SkinLoader;

class RootTest extends TestCase
{
    public function testGetInlineSkinCssDelegatesToSkinLoader(): void
    {
        $skinLoader = $this->createMock(SkinLoader::class);
        $skinLoader->expects($this->once())
            ->method('getInlineCss')
            ->willReturn(':root { --x: 1; }');

        $viewModel = new Root($skinLoader, $this->createStub(State::class), $this->createStub(ModuleStylesheets::class), $this->createStub(ProjectStylesheet::class), $this->createStub(UrlInterface::class), $this->createStub(InertNoticePreference::class), $this->createStub(FormKey::class));

        $this->assertSame(':root { --x: 1; }', $viewModel->getInlineSkinCss());
    }

    /**
     * The shims in root.phtml are silent outside developer mode, and this is the switch.
     *
     * Worth a test rather than trusting the one-liner: the whole point of phase 3 is that a
     * compatibility shim which says nothing is indistinguishable from one that is not there, and
     * a flag stuck at false would put every one of them back into that state without any symptom.
     */
    public function testIsDeveloperModeOnlyInDeveloperMode(): void
    {
        foreach ([State::MODE_DEVELOPER => true, State::MODE_PRODUCTION => false, State::MODE_DEFAULT => false] as $mode => $expected) {
            $appState = $this->createStub(State::class);
            $appState->method('getMode')->willReturn($mode);

            $this->assertSame($expected, (new Root($this->createStub(SkinLoader::class), $appState, $this->createStub(ModuleStylesheets::class), $this->createStub(ProjectStylesheet::class), $this->createStub(UrlInterface::class), $this->createStub(InertNoticePreference::class), $this->createStub(FormKey::class)))->isDeveloperMode(), $mode);
        }
    }

    public function testImplementsArgumentInterface(): void
    {
        $viewModel = new Root($this->createStub(SkinLoader::class), $this->createStub(State::class), $this->createStub(ModuleStylesheets::class), $this->createStub(ProjectStylesheet::class), $this->createStub(UrlInterface::class), $this->createStub(InertNoticePreference::class), $this->createStub(FormKey::class));

        $this->assertInstanceOf(\Magento\Framework\View\Element\Block\ArgumentInterface::class, $viewModel);
    }

    public function testGetModuleStylesheetIdsDelegatesToTheFinder(): void
    {
        $finder = $this->createStub(ModuleStylesheets::class);
        $finder->method('ids')->willReturn(['Acme_Grid::css/module.css']);

        $viewModel = new Root($this->createStub(SkinLoader::class), $this->createStub(State::class), $finder, $this->createStub(ProjectStylesheet::class), $this->createStub(UrlInterface::class), $this->createStub(InertNoticePreference::class), $this->createStub(FormKey::class));

        $this->assertSame(['Acme_Grid::css/module.css'], $viewModel->getModuleStylesheetIds());
    }

    public function testNoBuiltStylesheetMeansThePackagedOneServes(): void
    {
        $project = $this->createStub(ProjectStylesheet::class);
        $project->method('mtime')->willReturn(null);
        $url = $this->createMock(UrlInterface::class);
        $url->expects(self::never())->method('getBaseUrl');

        $viewModel = new Root($this->createStub(SkinLoader::class), $this->createStub(State::class), $this->createStub(ModuleStylesheets::class), $project, $url, $this->createStub(InertNoticePreference::class), $this->createStub(FormKey::class));

        $this->assertNull($viewModel->getProjectStylesheetUrl());
    }

    public function testABuiltStylesheetIsServedFromMediaWithItsMtimeAsCacheBuster(): void
    {
        $project = $this->createStub(ProjectStylesheet::class);
        $project->method('mtime')->willReturn(1757779200);
        $url = $this->createStub(UrlInterface::class);
        $url->method('getBaseUrl')->willReturn('https://shop.test/media/');

        $viewModel = new Root($this->createStub(SkinLoader::class), $this->createStub(State::class), $this->createStub(ModuleStylesheets::class), $project, $url, $this->createStub(InertNoticePreference::class), $this->createStub(FormKey::class));

        $this->assertSame('https://shop.test/media/nebula/app.css?v=1757779200', $viewModel->getProjectStylesheetUrl());
    }

    public function testGetFormKeyReturnsTheAdminFormKey(): void
    {
        $formKey = $this->createStub(FormKey::class);
        $formKey->method('getFormKey')->willReturn('AbC123xyz');

        $viewModel = new Root($this->createStub(SkinLoader::class), $this->createStub(State::class), $this->createStub(ModuleStylesheets::class), $this->createStub(ProjectStylesheet::class), $this->createStub(UrlInterface::class), $this->createStub(InertNoticePreference::class), $formKey);

        $this->assertSame('AbC123xyz', $viewModel->getFormKey());
    }
}
