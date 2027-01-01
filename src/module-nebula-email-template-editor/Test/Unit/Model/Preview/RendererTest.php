<?php

declare(strict_types=1);

namespace Nebula\EmailTemplateEditor\Test\Unit\Model\Preview;

use Magento\Email\Model\AbstractTemplate;
use Magento\Email\Model\Template;
use Magento\Email\Model\TemplateFactory;
use Magento\Framework\App\State;
use Magento\Framework\Filter\Input\MaliciousCode;
use Magento\Framework\View\DesignInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Nebula\EmailTemplateEditor\Model\Preview\PreviewStyles;
use Nebula\EmailTemplateEditor\Model\Preview\Renderer;
use RuntimeException;

class RendererTest extends TestCase
{
    private TemplateFactory&MockObject $templateFactory;
    private State&MockObject $appState;
    private MaliciousCode&MockObject $maliciousCode;
    private DesignInterface&MockObject $design;
    private LoggerInterface&MockObject $logger;
    private Template&MockObject $template;
    private Renderer $renderer;

    protected function setUp(): void
    {
        $this->templateFactory = $this->createMock(TemplateFactory::class);
        $this->appState = $this->createMock(State::class);
        $this->maliciousCode = $this->createMock(MaliciousCode::class);
        $this->design = $this->createMock(DesignInterface::class);
        $this->logger = $this->createMock(LoggerInterface::class);
        $this->template = $this->createMock(Template::class);

        $this->templateFactory->method('create')->willReturn($this->template);

        // Mirrors what Renderer::render() itself passes to
        // State::emulateAreaCode(): actually invoke the callback so the
        // "getProcessedTemplate() throws" path is exercised for real,
        // instead of just asserting the callable shape.
        $this->appState->method('emulateAreaCode')
            ->willReturnCallback(
                static fn (string $area, callable $callback, array $params = []) => $callback(...$params)
            );

        $this->maliciousCode->method('filter')->willReturnArgument(0);

        $this->renderer = new Renderer(
            $this->templateFactory,
            $this->appState,
            $this->maliciousCode,
            $this->design,
            $this->logger,
            new PreviewStyles()
        );
    }

    public function testRendersHtmlAndRevertsDesignOnSuccess(): void
    {
        $this->template->expects(self::once())->method('emulateDesign')->with(5);
        $this->template->expects(self::once())->method('revertDesign');
        $this->template->method('isPlain')->willReturn(false);
        $this->template->method('getProcessedTemplate')->willReturn('<html><body>Hi</body></html>');

        $result = $this->renderer->render([
            'type' => 'html',
            'text' => '{{var order.increment_id}}',
            'styles' => '',
            'storeId' => 5,
            'cssMode' => 'theme',
            'customCss' => '',
            'vars' => ['order' => ['increment_id' => '100000001']],
        ]);

        self::assertSame('<html><body>Hi</body></html>', $result['html']);
        self::assertSame([], $result['warnings']);
        self::assertNull($result['error']);
    }

    public function testEmulatesAndRevertsDesignEvenWhenRenderingThrows(): void
    {
        $this->template->expects(self::once())->method('emulateDesign')->with(5);
        $this->template->expects(self::once())->method('revertDesign');
        $this->template->method('getProcessedTemplate')
            ->willThrowException(new RuntimeException('Undefined directive boom'));
        // The raw detail is logged, never surfaced to the browser.
        $this->logger->expects(self::once())->method('error');

        $result = $this->renderer->render([
            'type' => 'html',
            'text' => '{{var nope}}',
            'styles' => '',
            'storeId' => 5,
            'cssMode' => 'theme',
            'customCss' => '',
            'vars' => [],
        ]);

        self::assertNotSame('', $result['html']);
        // A generic message is shown; the raw exception text must NOT leak to the client.
        self::assertStringNotContainsString('Undefined directive boom', $result['html']);
        self::assertStringNotContainsString('Undefined directive boom', (string) $result['error']);
        self::assertStringContainsString('could not be rendered', (string) $result['error']);
    }

    public function testRevertsDesignEvenWhenEmulateAreaCodeItselfThrows(): void
    {
        $this->appState = $this->createMock(State::class);
        $this->appState->method('emulateAreaCode')->willThrowException(new RuntimeException('area blew up'));

        $this->template->expects(self::once())->method('emulateDesign')->with(7);
        $this->template->expects(self::once())->method('revertDesign');

        $renderer = new Renderer(
            $this->templateFactory,
            $this->appState,
            $this->maliciousCode,
            $this->design,
            $this->logger,
            new PreviewStyles()
        );

        $result = $renderer->render([
            'type' => 'html',
            'text' => '',
            'styles' => '',
            'storeId' => 7,
            'cssMode' => 'theme',
            'customCss' => '',
            'vars' => [],
        ]);

        self::assertNotSame('', $result['html']);
        self::assertStringNotContainsString('area blew up', (string) $result['error']);
        self::assertStringContainsString('could not be rendered', (string) $result['error']);
    }

    public function testForcesThemeOnSharedDesignWhenForceThemeIdProvided(): void
    {
        $this->design->expects(self::once())
            ->method('setDesignTheme')
            ->with(3, AbstractTemplate::DEFAULT_DESIGN_AREA);

        $this->template->method('getProcessedTemplate')->willReturn('<html></html>');

        $this->renderer->render([
            'type' => 'html',
            'text' => '',
            'styles' => '',
            'storeId' => 5,
            'forceThemeId' => 3,
            'cssMode' => 'theme',
            'customCss' => '',
            'vars' => [],
        ]);
    }

    public function testDoesNotForceThemeWhenForceThemeIdIsEmpty(): void
    {
        $this->design->expects(self::never())->method('setDesignTheme');
        $this->template->method('getProcessedTemplate')->willReturn('<html></html>');

        $this->renderer->render([
            'type' => 'html',
            'text' => '',
            'styles' => '',
            'storeId' => 5,
            'forceThemeId' => null,
            'cssMode' => 'theme',
            'customCss' => '',
            'vars' => [],
        ]);
    }

    public function testInjectsCustomCssBeforeClosingHeadWhenCssModeIsCustom(): void
    {
        $this->template->method('getProcessedTemplate')
            ->willReturn('<html><head><title>t</title></head><body>Hi</body></html>');
        $this->template->expects(self::once())
            ->method('setVars')
            ->with(self::callback(
                static fn (array $vars) => ($vars['custom_email_css'] ?? null) === 'body{color:red}'
            ));

        $result = $this->renderer->render([
            'type' => 'html',
            'text' => '',
            'styles' => '',
            'storeId' => 5,
            'cssMode' => 'custom',
            'customCss' => 'body{color:red}',
            'vars' => [],
        ]);

        self::assertStringContainsString('<style>body{color:red}</style></head>', $result['html']);
    }

    public function testWrapsPlainTextTemplateOutputInPreTag(): void
    {
        $this->template->method('isPlain')->willReturn(true);
        $this->template->method('getProcessedTemplate')->willReturn('Hello <world>');

        $result = $this->renderer->render([
            'type' => 'text',
            'text' => 'Hello <world>',
            'styles' => '',
            'storeId' => 5,
            'cssMode' => 'theme',
            'customCss' => '',
            'vars' => [],
        ]);

        self::assertStringContainsString('<pre>Hello &lt;world&gt;</pre>', $result['html']);
    }
}
