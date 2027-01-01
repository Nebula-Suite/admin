<?php

declare(strict_types=1);

namespace Nebula\EmailTemplateEditor\Test\Unit\Model\Preview;

use HTMLPurifier;
use HTMLPurifier_Config;
use Magento\Email\Model\Template;
use Magento\Email\Model\TemplateFactory;
use Magento\Framework\App\State;
use Magento\Framework\Filter\Input\MaliciousCode;
use Magento\Framework\Filter\Input\PurifierInterface;
use Magento\Framework\View\DesignInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Nebula\EmailTemplateEditor\Model\Preview\PreviewStyles;
use Nebula\EmailTemplateEditor\Model\Preview\Renderer;

/**
 * Runs the renderer against Magento's real MaliciousCode filter (HTML purifier
 * included). The purifier URL-encodes `{{...}}` inside `src`/`href`, so it may
 * only ever see rendered output, never the raw template text.
 */
class RendererPurifyTest extends TestCase
{
    private Template&MockObject $template;
    private Renderer $renderer;

    protected function setUp(): void
    {
        $purifier = new class implements PurifierInterface {
            public function purify($content)
            {
                $config = HTMLPurifier_Config::createDefault();
                $config->set('Cache.DefinitionImpl', null);

                return (new HTMLPurifier($config))->purify($content);
            }
        };

        // Setters stay real: platform patches turn some magic ones into declared methods.
        $this->template = $this->createPartialMock(
            Template::class,
            ['emulateDesign', 'revertDesign', 'setVars', 'isPlain', 'getProcessedTemplate']
        );
        $templateFactory = $this->createMock(TemplateFactory::class);
        $templateFactory->method('create')->willReturn($this->template);

        $appState = $this->createMock(State::class);
        $appState->method('emulateAreaCode')->willReturnCallback(
            static fn (string $area, callable $callback, array $params = []) => $callback(...$params)
        );

        $this->renderer = new Renderer(
            $templateFactory,
            $appState,
            new MaliciousCode($purifier),
            $this->createMock(DesignInterface::class),
            $this->createMock(LoggerInterface::class),
            new PreviewStyles()
        );
    }

    public function testDirectivesInSrcAndHrefReachTheTemplateEngineUntouched(): void
    {
        $text = '<a href="{{store url=""}}"><img src="{{var logo_url}}"/></a>';
        $this->template->method('isPlain')->willReturn(false);
        $this->template->method('getProcessedTemplate')->willReturn('<p>ok</p>');

        $this->renderer->render(['type' => 'html', 'text' => $text, 'storeId' => 1, 'vars' => []]);

        self::assertSame($text, $this->template->getData('template_text'));
    }

    public function testRenderedOutputStillLosesScriptAndEventHandlers(): void
    {
        $this->template->method('isPlain')->willReturn(false);
        $this->template->method('getProcessedTemplate')->willReturn(
            '<p onclick="steal()">Hi</p><img src="https://example.test/a.png" onerror="steal()"><script>steal()</script>'
        );

        $html = $this->renderer->render(['type' => 'html', 'text' => '', 'storeId' => 1, 'vars' => []])['html'];

        self::assertStringContainsString('Hi', $html);
        self::assertStringNotContainsString('<script', $html);
        self::assertStringNotContainsString('onclick', $html);
        self::assertStringNotContainsString('onerror', $html);
    }

    public function testHeadStylesSurviveAndTheRestIsPurifiedAsBefore(): void
    {
        $this->template->method('isPlain')->willReturn(false);
        $this->template->method('getProcessedTemplate')->willReturn(
            '<html><head><title>t</title><style type="text/css">a:hover{color:#b4560f}'
            . '@media only screen and (max-width:639px){.main{width:100%}}</style></head>'
            . '<body><style>p{color:red}</style><p onclick="steal()">Hi</p></body></html>'
        );

        $html = $this->renderer->render(['type' => 'html', 'text' => '', 'storeId' => 1, 'vars' => []])['html'];

        self::assertSame(
            '<style>a:hover{color:#b4560f}@media only screen and (max-width:639px){.main{width:100%}}</style>'
            . '<p>Hi</p>',
            $html
        );
    }

    public function testCustomCssComesAfterTheHeadStylesAndCannotCloseItsTag(): void
    {
        $this->template->method('isPlain')->willReturn(false);
        $this->template->method('getProcessedTemplate')->willReturn(
            '<html><head><style>a{color:red}</style></head><body><p>Hi</p></body></html>'
        );

        $html = $this->renderer->render([
            'type' => 'html',
            'text' => '',
            'storeId' => 1,
            'vars' => [],
            'cssMode' => 'both',
            'customCss' => 'a{color:blue}</style><script>steal()</script>',
        ])['html'];

        self::assertStringStartsWith('<style>a{color:red}</style><style>a{color:blue}', $html);
        self::assertStringEndsWith('</style><p>Hi</p>', $html);
        self::assertStringNotContainsString('<script', $html);
        self::assertSame(2, substr_count($html, '</style'));
    }

    public function testASentMailKeepsItsCssAsWritten(): void
    {
        $head = '@import url(https://example.test/f.css?wght@400;700);a{background:url(https://example.test/a.png)}';
        $custom = '@font-face{font-family:X;src:url(https://example.test/x.woff2)}<!-- p{color:red} -->';
        $this->template->method('isPlain')->willReturn(false);
        $this->template->method('getProcessedTemplate')->willReturn(
            '<html><head><style>' . $head . '</style></head><body><p onclick="steal()">Hi</p></body></html>'
        );
        $request = [
            'type' => 'html',
            'text' => '',
            'storeId' => 1,
            'vars' => [],
            'cssMode' => 'both',
            'customCss' => $custom,
        ];

        self::assertSame(
            '<style>' . $head . '</style><style>' . $custom . '</style><p>Hi</p>',
            $this->renderer->render($request, forSending: true)['html']
        );
        self::assertStringNotContainsString('example.test', $this->renderer->render($request)['html']);
    }
}
