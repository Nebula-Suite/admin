<?php

declare(strict_types=1);

namespace Nebula\Quill\Test\Unit\Model;

use Magento\Backend\Model\UrlInterface as BackendUrl;
use Magento\Cms\Model\Wysiwyg\Config as WysiwygConfig;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Escaper;
use Magento\Framework\Translate\InlineInterface;
use Magento\Framework\ZendEscaper;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Ui\Model\Config as UiConfig;
use PHPUnit\Framework\TestCase;
use Nebula\Core\Api\V1\TranslatePromptInterface;
use Nebula\Core\Model\Edition;
use Nebula\Form\Model\Field\DefaultWysiwygRenderer;
use Nebula\Quill\Model\Config\QuillConfig;
use Nebula\Quill\Model\Field\QuillWysiwygRenderer;

/**
 * Which editor a wysiwyg field gets, and what the Translate button does.
 *
 * Two things here are worth pinning. Quill must only take over when the admin
 * has actually selected it *and* the wysiwyg is enabled — an editor that
 * replaces the configured one regardless of configuration is not a default, it
 * is a hijack, and the fallback is the only way back to stock behaviour.
 *
 * And the Translate button is a three-state policy, not a boolean. Translating
 * only means something into one store view's language, so the button is hidden
 * on "All Store Views" **even with Pro installed**. Getting that wrong offers a
 * translation target that does not exist.
 */
class QuillWysiwygRendererTest extends TestCase
{
    private function quillConfig(bool $enabled, bool $selected): QuillConfig
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(
            static fn (string $path): ?string => $path === UiConfig::WYSIWYG_EDITOR_CONFIG_PATH
                ? ($selected ? QuillConfig::EDITOR_ADAPTER_PATH : 'Magento_Tinymce3/tinymce3Adapter')
                : null
        );

        $wysiwyg = $this->createStub(WysiwygConfig::class);
        $wysiwyg->method('isEnabled')->willReturn($enabled);

        return new QuillConfig($scopeConfig, $wysiwyg);
    }

    private function renderer(
        bool $enabled = true,
        bool $selected = true,
        int $storeId = 1,
        bool $proInstalled = false,
        bool $marketing = false
    ): QuillWysiwygRenderer {
        $fallback = $this->createStub(DefaultWysiwygRenderer::class);
        $fallback->method('render')->willReturn('<!--fallback-->');

        $escaper = $this->createStub(Escaper::class);
        $escaper->method('escapeHtml')->willReturnArgument(0);
        $escaper->method('escapeHtmlAttr')->willReturnArgument(0);
        $escaper->method('escapeJs')->willReturnArgument(0);

        $request = $this->createStub(RequestInterface::class);
        $request->method('getParam')->willReturn($storeId);

        $backendUrl = $this->createStub(BackendUrl::class);
        $backendUrl->method('getUrl')->willReturn('http://admin.test/nebula_ai_translate/quill/translate/');

        $store = $this->createStub(StoreInterface::class);
        $store->method('getName')->willReturn('Dutch Store View');
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        $prompt = $this->createStub(TranslatePromptInterface::class);
        $prompt->method('isMarketingEnabled')->willReturn($marketing);
        $prompt->method('getDialogPayload')->willReturn(['title' => 'AI Translate', 'cta' => 'Learn more']);

        return new QuillWysiwygRenderer(
            $this->quillConfig($enabled, $selected),
            $fallback,
            $escaper,
            $request,
            $backendUrl,
            $storeManager,
            $prompt,
            $this->edition($proInstalled)
        );
    }

    private function edition(bool $pro): Edition
    {
        $edition = $this->createStub(Edition::class);
        $edition->method('isPro')->willReturn($pro);

        return $edition;
    }

    /** The x-data config, decoded back out of the rendered attribute. */
    private function renderedConfig(QuillWysiwygRenderer $renderer): array
    {
        $html = $renderer->render('field_id', 'field_name', '<p>hi</p>', $this->encodedJson(['id' => 'x']), '', '');

        preg_match('/x-data="nebulaField_quill\((.*?)\)"/s', $html, $m);
        self::assertNotEmpty($m, 'the Alpine config could not be read back out of the markup');

        return (array) json_decode(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'), true);
    }

    /**
     * The config as the real Escaper hands it to the renderer: braces, colons and brackets
     * become numeric entities (`&#x7B;`), which htmlspecialchars_decode does not decode.
     *
     * @param array<string, mixed> $config
     */
    private function encodedJson(array $config): string
    {
        $inline = $this->createStub(InlineInterface::class);
        $inline->method('isAllowed')->willReturn(false);
        $escaper = new Escaper();
        (new \ReflectionProperty(Escaper::class, 'translateInline'))->setValue($escaper, $inline);
        (new \ReflectionProperty(Escaper::class, 'escaper'))->setValue($escaper, new ZendEscaper());

        return $escaper->escapeHtmlAttr((string) json_encode($config));
    }

    // ------------------------------------------------------------- config

    public function testQuillIsUsedOnlyWhenEnabledAndSelected(): void
    {
        $this->assertTrue($this->quillConfig(true, true)->shouldUseQuill());
        $this->assertFalse($this->quillConfig(false, true)->shouldUseQuill(), 'wysiwyg off');
        $this->assertFalse($this->quillConfig(true, false)->shouldUseQuill(), 'another editor selected');
        $this->assertFalse($this->quillConfig(false, false)->shouldUseQuill());
    }

    // ----------------------------------------------------------- fallback

    /**
     * The route back to stock. If this ever stopped delegating, choosing any
     * other editor in configuration would have no effect.
     */
    public function testAnotherConfiguredEditorGetsTheStockRendererUntouched(): void
    {
        $html = $this->renderer(true, false)->render('id', 'name', 'v', '{}', '', '');

        $this->assertSame('<!--fallback-->', $html);
    }

    public function testWysiwygDisabledAlsoFallsBack(): void
    {
        $this->assertSame('<!--fallback-->', $this->renderer(false, true)->render('id', 'name', 'v', '{}', '', ''));
    }

    // ---------------------------------------------------------- rendering

    public function testTheFieldIdAndNameReachTheTextarea(): void
    {
        $html = $this->renderer()->render('my_field', 'my[name]', '<p>hi</p>', $this->encodedJson([]), '', 'cls');

        $this->assertStringContainsString('id="my_field"', $html);
        $this->assertStringContainsString('name="my[name]"', $html);
        $this->assertStringContainsString('nebula-quill-source', $html);
    }

    /**
     * The stored value goes into a textarea that is also the fallback input, so
     * it has to survive even when the visual editor never boots.
     */
    public function testTheStoredValueIsRenderedIntoTheTextarea(): void
    {
        $html = $this->renderer()->render('id', 'name', 'STORED-VALUE', $this->encodedJson([]), '', '');

        $this->assertStringContainsString('STORED-VALUE</textarea>', $html);
    }

    /**
     * The visual toggle is always offered: #221's swap is fixed (the deterministic
     * `swapEditorHtml` full replace), so returning to the visual editor no longer detaches the
     * model. The #259 one-way-door latch and its "reload the page" message are gone with it.
     */
    /**
     * The toggle must carry no visibility gate at all, whatever it is called.
     *
     * Asserting the absence of the literal `sourceLatched` only pins one spelling: re-gating the
     * button as `x-show="!someOtherFlag"` would leave that assertion green while taking the
     * control away again, which is the whole of #221's symptom. So this reads the toggle's own
     * tag and refuses any gating attribute on it.
     */
    public function testTheVisualToggleIsAlwaysOffered(): void
    {
        $html = $this->renderer()->render('id', 'name', '<p>hi</p>', $this->encodedJson([]), '', '');

        $this->assertStringContainsString('@click="toggleSourceMode()"', $html);
        $this->assertStringNotContainsString('sourceLatched', $html);
        $this->assertStringNotContainsString('Reload the page to return to the visual editor.', $html);

        $matched = preg_match('/<button\b[^>]*class="nebula-quill-toggle"[^>]*>/', $html, $m);
        $this->assertSame(1, $matched, 'The toggle button was not rendered at all.');

        $this->assertSame(
            0,
            preg_match('/\bx-(show|if|cloak)\b|\bdisabled\b/', $m[0]),
            'The visual toggle carries a visibility gate: ' . $m[0]
        );
    }

    // -------------------------------------------------- translate policy

    /**
     * The case that is easy to get backwards. Translating targets one store
     * view's language, so on default scope the button is hidden even though Pro
     * is installed and would otherwise offer it.
     */
    public function testTranslateIsHiddenOnDefaultScopeEvenWithPro(): void
    {
        $config = $this->renderedConfig($this->renderer(true, true, 0, true, true));

        $this->assertSame('hidden', $config['translate']['mode']);
    }

    public function testTranslateIsAvailableOnAStoreViewWithPro(): void
    {
        $config = $this->renderedConfig($this->renderer(true, true, 3, true, false));

        $this->assertSame('available', $config['translate']['mode']);
        $this->assertSame(3, $config['translate']['storeId']);
        $this->assertSame('Dutch Store View', $config['translate']['label']);
        $this->assertStringContainsString('nebula_ai_translate', $config['translate']['url']);
    }

    /** Pro absent, marketing on: offer it rather than pretending it is not there. */
    public function testTranslateBecomesAnUpsellWithoutPro(): void
    {
        $config = $this->renderedConfig($this->renderer(true, true, 3, false, true));

        $this->assertSame('upsell', $config['translate']['mode']);
        $this->assertSame('AI Translate', $config['translate']['upsell']['title']);
    }

    /** Marketing off means no upsell anywhere, not a quieter one. */
    public function testTranslateIsHiddenWithoutProWhenMarketingIsOff(): void
    {
        $config = $this->renderedConfig($this->renderer(true, true, 3, false, false));

        $this->assertSame('hidden', $config['translate']['mode']);
        $this->assertArrayNotHasKey('upsell', $config['translate']);
    }

    /**
     * Pro installed wins outright: no upsell is offered for a feature that is
     * already there, whatever the marketing flag says.
     */
    public function testProNeverSeesAnUpsell(): void
    {
        $config = $this->renderedConfig($this->renderer(true, true, 3, true, true));

        $this->assertSame('available', $config['translate']['mode']);
    }

    // ------------------------------------------------------ config merge

    /** The translate block is added to the field's config, not substituted for it. */
    public function testTheExistingFieldConfigSurvivesTheMerge(): void
    {
        $html = $this->renderer()->render(
            'id',
            'name',
            '',
            $this->encodedJson(['id' => 'field_1', 'toolbar' => ['bold', 'italic']]),
            '',
            ''
        );

        preg_match('/x-data="nebulaField_quill\((.*?)\)"/s', $html, $m);
        $config = (array) json_decode(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'), true);

        $this->assertSame('field_1', $config['id']);
        $this->assertSame(['bold', 'italic'], $config['toolbar']);
        $this->assertArrayHasKey('translate', $config);
    }

    /**
     * A config that cannot be decoded is passed through untouched rather than
     * replaced — a field rendering with no config at all is worse than one
     * rendering without the Translate button.
     */
    public function testAnUndecodableConfigIsLeftAlone(): void
    {
        $html = $this->renderer()->render('id', 'name', '', 'not json', '', '');

        $this->assertStringContainsString('nebulaField_quill(not json)', $html);
    }

    /** A store that cannot be loaded must not take the field down. */
    public function testAnUnloadableStoreLeavesTheLabelEmptyRatherThanThrowing(): void
    {
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willThrowException(new \RuntimeException('gone'));

        $escaper = $this->createStub(Escaper::class);
        $escaper->method('escapeHtml')->willReturnArgument(0);
        $escaper->method('escapeHtmlAttr')->willReturnArgument(0);
        $escaper->method('escapeJs')->willReturnArgument(0);

        $request = $this->createStub(RequestInterface::class);
        $request->method('getParam')->willReturn(3);

        $prompt = $this->createStub(TranslatePromptInterface::class);

        $renderer = new QuillWysiwygRenderer(
            $this->quillConfig(true, true),
            $this->createStub(DefaultWysiwygRenderer::class),
            $escaper,
            $request,
            $this->createStub(BackendUrl::class),
            $storeManager,
            $prompt,
            $this->edition(true)
        );

        $config = $this->renderedConfig($renderer);

        $this->assertSame('available', $config['translate']['mode']);
        $this->assertSame('', $config['translate']['label']);
    }
}
