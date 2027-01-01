<?php

declare(strict_types=1);

namespace Nebula\Directive\Test\Unit\Model;

use Magento\Framework\DataObject;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Widget\Helper\Conditions;
use Magento\Widget\Model\Widget;
use PHPUnit\Framework\TestCase;
use Nebula\Component\ViewModel\RuleEditor;
use Nebula\Directive\Model\WidgetProvider;
use Nebula\Theme\Model\Registry\WidgetChooserRegistry;
use Nebula\Theme\ViewModel\WidgetChooser\CmsPage;

/**
 * The widget picker's server half.
 *
 * The picker builds a `{{widget}}` directive that is written into page content,
 * so a wrong answer here is persisted, not just displayed.
 *
 * `buildDirective()` reads as though it has two guards. Only one of them works.
 * The conditions guard does: a widget whose conditions are empty is refused,
 * rather than emitting a directive that matches everything in the catalogue.
 * The `unsupported` guard cannot fire at all, because nothing produces that
 * type — recorded as OPEN-WAVES D26 and pinned below as it behaves rather than
 * as it reads.
 *
 * `resolveParamType()` is private and tested through `getParams()`, because the
 * mapping only matters in terms of what the client is told to render.
 */
class WidgetProviderTest extends TestCase
{
    /** @param array<string, DataObject> $parameters */
    private function provider(array $parameters = [], string $declaration = '{{widget}}'): WidgetProvider
    {
        $widget = $this->createStub(Widget::class);
        $widget->method('getConfigAsObject')->willReturn(new DataObject(['parameters' => $parameters]));
        $widget->method('getWidgetDeclaration')->willReturn($declaration);
        $widget->method('getWidgetsArray')->willReturn([
            ['type' => 'Magento\Cms\Block\Widget\Block', 'name' => 'CMS Static Block', 'description' => 'A block'],
        ]);
        $widget->method('getPlaceholderImageUrl')->willReturn('http://example.com/placeholder.png');

        return new WidgetProvider(
            $widget,
            $this->createStub(ObjectManagerInterface::class),
            $this->createStub(WidgetChooserRegistry::class),
            $this->createStub(RuleEditor::class),
            $this->createStub(Conditions::class),
            new Json(),
            $this->createStub(CmsPage::class)
        );
    }

    /** @param array<string, mixed> $data */
    private function param(array $data): DataObject
    {
        return new DataObject($data);
    }

    // ------------------------------------------------------------- types

    public function testTheWidgetListIsMappedForTheClient(): void
    {
        $types = $this->provider()->getTypes()['types'];

        $this->assertSame('Magento\Cms\Block\Widget\Block', $types[0]['code']);
        $this->assertSame('CMS Static Block', $types[0]['name']);
        $this->assertSame('http://example.com/placeholder.png', $types[0]['placeholderUrl']);
    }

    public function testTheLookupIsKeyedByWidgetCode(): void
    {
        $lookup = $this->provider()->getLookup();

        $this->assertSame(['Magento\Cms\Block\Widget\Block'], array_keys($lookup));
        $this->assertSame('CMS Static Block', $lookup['Magento\Cms\Block\Widget\Block']['name']);
    }

    // ------------------------------------------------------------ params

    public function testALineBreakTagInADescriptionBecomesANewline(): void
    {
        $params = $this->provider(['lifetime' => $this->param([
            'type' => 'text',
            'description' => "In seconds.\n            <br/>If not set, 86400.<BR> Or <br />less.",
        ])])->getParams('Some\Widget')['params'];

        $this->assertSame("In seconds.\nIf not set, 86400.\nOr\nless.", $params[0]['description']);
    }

    public function testOtherMarkupInADescriptionStaysText(): void
    {
        $params = $this->provider(['title' => $this->param([
            'type' => 'text',
            'description' => '<img src=x onerror=alert(1)> <b>Title</b>',
        ])])->getParams('Some\Widget')['params'];

        $this->assertSame('<img src=x onerror=alert(1)> <b>Title</b>', $params[0]['description']);
    }

    public function testAPlainParameterBecomesAText(): void
    {
        $params = $this->provider(['title' => $this->param(['label' => 'Title', 'type' => 'text'])])
            ->getParams('Some\Widget')['params'];

        $this->assertSame('title', $params[0]['name']);
        $this->assertSame('Title', $params[0]['label']);
        $this->assertSame('text', $params[0]['type']);
    }

    /** An unrecognised type must still render as something the admin can fill. */
    public function testAnUnknownParameterTypeFallsBackToText(): void
    {
        $params = $this->provider(['x' => $this->param(['type' => 'something_new'])])
            ->getParams('Some\Widget')['params'];

        $this->assertSame('text', $params[0]['type']);
    }

    /**
     * A multiselect is sent as a select carrying `multiple`, because the client
     * renders one control for both.
     */
    public function testAMultiselectIsSentAsASelectThatIsMultiple(): void
    {
        $params = $this->provider(['x' => $this->param(['type' => 'multiselect', 'values' => []])])
            ->getParams('Some\Widget')['params'];

        $this->assertSame('select', $params[0]['type']);
        $this->assertTrue($params[0]['multiple']);
    }

    public function testASingleSelectIsNotMultiple(): void
    {
        $params = $this->provider(['x' => $this->param(['type' => 'select', 'values' => []])])
            ->getParams('Some\Widget')['params'];

        $this->assertSame('select', $params[0]['type']);
        $this->assertFalse($params[0]['multiple']);
    }

    /** A `helper_block` means a chooser regardless of what `type` says. */
    public function testAHelperBlockMakesItAChooser(): void
    {
        $params = $this->provider([
            'page_id' => $this->param(['type' => 'text', 'helper_block' => new DataObject([])]),
        ])->getParams('Some\Widget')['params'];

        $this->assertSame('chooser', $params[0]['type']);
    }

    /** Conditions are recognised by the FQCN shape, not by an exact class. */
    public function testAConditionsParameterIsRecognisedByItsClassName(): void
    {
        $params = $this->provider([
            'conditions' => $this->param(['type' => 'Magento\CatalogWidget\Model\Rule\Condition\Combine']),
        ])->getParams('Some\Widget')['params'];

        $this->assertSame('conditions', $params[0]['type']);
        $this->assertArrayHasKey('ruleEditorConfig', $params[0]);
    }

    public function testRequiredIsPassedThroughAsABoolean(): void
    {
        $params = $this->provider(['x' => $this->param(['required' => '1'])])
            ->getParams('Some\Widget')['params'];

        $this->assertTrue($params[0]['required']);
    }

    /** Anything that is not a DataObject is not a parameter declaration. */
    public function testNonParameterEntriesAreSkipped(): void
    {
        $provider = $this->provider(['junk' => new DataObject([])] + ['ok' => $this->param(['type' => 'text'])]);

        $this->assertCount(2, $provider->getParams('Some\Widget')['params']);
    }

    // --------------------------------------------------------- directive

    public function testADirectiveIsBuiltFromTheParameters(): void
    {
        $result = $this->provider([], '{{widget type="Some\Widget"}}')->buildDirective('Some\Widget', ['a' => 'b']);

        $this->assertSame('{{widget type="Some\Widget"}}', $result['directive']);
    }

    /**
     * The `unsupported` guard in `buildDirective()` cannot fire — see
     * OPEN-WAVES D26. `resolveParamType()` has no arm that returns
     * `'unsupported'`; its `default` returns `'text'`, so a parameter type the
     * picker does not know becomes a plain text input and the directive is
     * built from whatever was typed into it.
     *
     * Measured against stock 2.4.9 first: the only parameter types core
     * declares are text, select, multiselect, conditions and block, and block
     * carries a chooser so it resolves to `chooser` before the match. So
     * nothing in a stock install reaches the fallback, which is why this has
     * never been noticed. A third-party widget with its own type would.
     *
     * Asserted as it behaves, not as it reads, so that changing either the
     * guard or the fallback produces a failing test rather than a silent shift.
     */
    public function testAnUnknownParameterTypeBecomesTextRatherThanBeingRefused(): void
    {
        $result = $this->provider([
            'weird' => $this->param(['type' => 'something_custom', 'required' => true, 'label' => 'Weird Option']),
        ])->buildDirective('Some\Widget', []);

        $this->assertSame('{{widget}}', $result['directive'], 'D26: the guard is unreachable');

        $params = $this->provider([
            'weird' => $this->param(['type' => 'something_custom', 'required' => true, 'label' => 'Weird Option']),
        ])->getParams('Some\Widget')['params'];

        $this->assertSame('text', $params[0]['type']);
        $this->assertTrue($params[0]['required']);
    }

    /**
     * A conditions widget with no conditions matches the entire catalogue. That
     * is almost never what was meant, and it is written into page content.
     */
    public function testAConditionsWidgetWithNoConditionsIsRefused(): void
    {
        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('at least one condition');

        $this->provider([
            'conditions' => $this->param(['type' => 'Magento\CatalogWidget\Model\Rule\Condition\Combine']),
        ])->buildDirective('Some\Widget', []);
    }

    public function testAConditionsWidgetWithConditionsIsBuilt(): void
    {
        $result = $this->provider([
            'conditions' => $this->param(['type' => 'Magento\CatalogWidget\Model\Rule\Condition\Combine']),
        ])->buildDirective('Some\Widget', ['conditions' => ['1' => ['type' => 'x']]]);

        $this->assertSame('{{widget}}', $result['directive']);
    }

    public function testAnEmptyWidgetTypeIsRefusedByBothEntryPoints(): void
    {
        foreach (['getParams', 'buildDirective'] as $method) {
            try {
                $this->provider()->{$method}('', []);
                $this->fail(sprintf('%s() accepted an empty widget type', $method));
            } catch (LocalizedException $e) {
                $this->assertStringContainsString('Widget type is required', (string) $e->getMessage());
            }
        }
    }
}
