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

        $this->template = $this->createMock(Template::class);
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
            $this->createMock(LoggerInterface::class)
        );
    }

    public function testDirectivesInSrcAndHrefReachTheTemplateEngineUntouched(): void
    {
        $text = '<a href="{{store url=""}}"><img src="{{var logo_url}}"/></a>';
        $setText = [];
        $this->template->method('__call')->willReturnCallback(
            function (string $method, array $args) use (&$setText) {
                if ($method === 'setTemplateText') {
                    $setText[] = $args[0];
                }

                return $this->template;
            }
        );
        $this->template->method('isPlain')->willReturn(false);
        $this->template->method('getProcessedTemplate')->willReturn('<p>ok</p>');

        $this->renderer->render(['type' => 'html', 'text' => $text, 'storeId' => 1, 'vars' => []]);

        self::assertSame([$text], $setText);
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
}
