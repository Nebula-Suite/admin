<?php

declare(strict_types=1);

namespace Nebula\Form\Test\Unit\Block;

use Magento\Framework\App\RequestInterface;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Escaper;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager as UnitObjectManagerHelper;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\Template\Context;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Nebula\Component\Api\V1\DefinitionResolverInterface;
use Nebula\Component\Api\V1\SnippetResolverInterface;
use Nebula\Component\Model\Authorization\DefinitionAccessControl;
use Nebula\Component\Model\DataProviderResolver;
use Nebula\Component\Model\OptionSourceResolver;
use Nebula\Component\Model\PhtmlRenderer;
use Nebula\Component\Model\SnippetViewModelRegistry;
use Nebula\Form\Block\Form;
use Nebula\Form\Model\Definition\FormDefinitionNormalizer;
use Nebula\Form\Model\FieldNamer;
use Nebula\Form\Model\Form\FieldsetLayoutBuilder;
use Nebula\Form\Model\Form\HiddenInputResolver;
use Nebula\Form\Model\Form\LayoutNodeFlattener;
use Nebula\Form\Model\Form\SectionRenderer;

class FormTest extends TestCase
{
    /** @var \Nebula\Component\Api\V1\DefinitionResolverInterface&\PHPUnit\Framework\MockObject\MockObject */
    private MockObject $definitionResolver;

    /** @var \Nebula\Component\Api\V1\SnippetResolverInterface&\PHPUnit\Framework\MockObject\MockObject */
    private MockObject $snippetResolver;

    /** @var \Nebula\Component\Model\DataProviderResolver&\PHPUnit\Framework\MockObject\MockObject */
    private MockObject $dataProviderResolver;

    /** @var \Nebula\Component\Model\OptionSourceResolver&\PHPUnit\Framework\MockObject\MockObject */
    private MockObject $optionSourceResolver;

    /** @var \Magento\Framework\Data\Form\FormKey&\PHPUnit\Framework\MockObject\MockObject */
    private MockObject $formKey;

    /** @var \Magento\Framework\App\RequestInterface&\PHPUnit\Framework\MockObject\MockObject */
    private MockObject $request;

    /** @var \Magento\Framework\UrlInterface&\PHPUnit\Framework\MockObject\MockObject */
    private MockObject $urlBuilder;

    /** @var \Magento\Framework\View\Element\Template\Context&\PHPUnit\Framework\MockObject\MockObject */
    private MockObject $context;

    /** @var \Psr\Log\LoggerInterface&\PHPUnit\Framework\MockObject\MockObject */
    private MockObject $logger;

    /** @var \Nebula\Component\Model\Authorization\DefinitionAccessControl&\PHPUnit\Framework\MockObject\MockObject */
    private MockObject $definitionAccessControl;

    private bool $allowed = true;

    protected function setUp(): void
    {
        $this->definitionResolver = $this->createMock(DefinitionResolverInterface::class);
        $this->snippetResolver = $this->createMock(SnippetResolverInterface::class);
        $this->dataProviderResolver = $this->createMock(DataProviderResolver::class);
        $this->optionSourceResolver = $this->createMock(OptionSourceResolver::class);
        $this->formKey = $this->createMock(FormKey::class);
        $this->request = $this->createMock(RequestInterface::class);
        $this->urlBuilder = $this->createMock(UrlInterface::class);

        $escaper = $this->createStub(Escaper::class);
        $escaper->method('escapeHtml')->willReturnArgument(0);
        $escaper->method('escapeHtmlAttr')->willReturnArgument(0);
        $escaper->method('escapeUrl')->willReturnArgument(0);

        $this->context = $this->createMock(Context::class);
        $this->context->method('getRequest')->willReturn($this->request);
        $this->context->method('getUrlBuilder')->willReturn($this->urlBuilder);
        $this->context->method('getEscaper')->willReturn($escaper);
        $this->logger = $this->createMock(LoggerInterface::class);
        $this->context->method('getLogger')->willReturn($this->logger);

        $this->definitionAccessControl = $this->createMock(DefinitionAccessControl::class);
        $this->definitionAccessControl->method('isAllowed')->willReturnCallback(fn (): bool => $this->allowed);
    }

    public function testDeniedComponentDoesNotRenderOrLoadItsProvider(): void
    {
        $this->allowed = false;
        $block = $this->buildBlock('customer_group_edit');
        $this->dataProviderResolver->expects($this->never())->method('fetch');
        self::assertSame([], $block->getEntityData());
        self::assertSame('', $block->toHtml());
    }

    // =========================================================================
    // customer_group_edit fixture (classic fieldsets, two-column)
    // =========================================================================

    public function testWitnessUnknownFieldTypeLogsOncePerType(): void
    {
        $block = $this->buildBlock('customer_group_edit');

        $this->logger->expects($this->once())->method('warning')->with($this->logicalAnd(
            $this->stringContains("'customer_group_edit'"),
            $this->stringContains("'content'"),
            $this->stringContains("'wysiwig'"),
            $this->stringContains('text input')
        ));

        $block->witnessUnknownFieldType('wysiwig', 'content');
        $block->witnessUnknownFieldType('wysiwig', 'another_field');
    }

    /**
     * The witness only counts if the template actually calls it (#349): both
     * text-input fallback sites in form.phtml must witness before they fall
     * back. A method nothing calls would read as coverage while the render
     * stays silent.
     */
    public function testFormTemplateWiresTheWitnessAtBothFallbackSites(): void
    {
        $template = (string) file_get_contents(
            __DIR__ . '/../../../view/adminhtml/templates/form.phtml'
        );

        self::assertSame(
            2,
            substr_count($template, "witnessUnknownFieldType(\$fieldType, \$fKey)"),
            'form.phtml must call the unknown-type witness at both of its text-input fallback sites'
        );
        self::assertSame(
            2,
            substr_count($template, "/field/text.phtml"),
            'expected exactly the two known text-input fallback sites; a new one must witness too'
        );
    }

    public function testGetFormIdReturnsConfiguredId(): void
    {
        $block = $this->buildBlock('customer_group_edit');

        $this->assertSame('customer_group_edit', $block->getFormId());
    }

    public function testGetFieldsetsSortsByPosition(): void
    {
        $block = $this->buildBlock('customer_group_edit');

        $fieldsets = $block->getFieldsets();

        $this->assertSame(
            ['general', 'meta', 'notes'],
            array_keys($fieldsets),
            'Fieldsets must be ordered by position'
        );
        $this->assertCount(3, $fieldsets);
    }

    public function testGetSortedFieldsOrdersByPosition(): void
    {
        $block = $this->buildBlock('customer_group_edit');

        $fieldsets = $block->getFieldsets();
        $fields = $block->getSortedFields($fieldsets['general']);

        $this->assertSame(
            ['customer_group_code', 'tax_class_id'],
            array_keys($fields)
        );
    }

    public function testGetLayoutTreeIsEmptyWhenFixtureHasNoLayoutKey(): void
    {
        $block = $this->buildBlock('customer_group_edit');

        $this->assertSame([], $block->getLayoutTree());
    }

    public function testGetRenderableNodesFromFieldsetsProducesTwoColumnMarkers(): void
    {
        $block = $this->buildBlock('customer_group_edit');

        $nodes = $block->getRenderableNodes();

        // Expect: row_start, general, col_break, meta, row_end, then notes (full)
        $markers = array_values(array_filter(array_map(
            static fn (array $n): ?string => $n['__marker'] ?? null,
            $nodes
        )));

        $this->assertSame(['row_start', 'col_break', 'row_end'], $markers);
        $this->assertCount(6, $nodes);
    }

    public function testIsNewEntityTrueWhenNoIdParam(): void
    {
        $this->request->method('getParam')->willReturn(null);
        $block = $this->buildBlock('customer_group_edit');

        $this->assertTrue($block->isNewEntity());
        $this->assertNull($block->getEntityId());
    }

    public function testIsNewEntityFalseWhenIdParamPresent(): void
    {
        $this->request->method('getParam')->willReturnCallback(
            static fn (string $key, mixed $default = null): mixed => $key === 'id' ? 42 : $default
        );
        $block = $this->buildBlock('customer_group_edit');

        $this->assertFalse($block->isNewEntity());
        $this->assertSame('42', $block->getEntityId());
    }

    public function testGetEntityDataFallsBackToDefaultsWhenCreating(): void
    {
        $this->request->method('getParam')->willReturn(null);
        $block = $this->buildBlock('customer_group_edit');

        // Default for customer_group_code is "" per fixture
        $this->assertSame(['customer_group_code' => ''], $block->getEntityData());
        $this->assertSame('', $block->getFieldValue('customer_group_code'));
        $this->assertNull($block->getFieldValue('unknown'));
    }

    public function testUiFieldNameLoadsNestedProviderValueAndHiddenFieldsStayHidden(): void
    {
        $fieldset = ['fields' => [
            'title_ui' => ['type' => 'text', 'submitName' => 'post[title]', 'valuePath' => 'post[title]'],
            'internal' => ['type' => 'text', 'visible' => false],
        ]];
        $block = $this->buildBlockWithDefinition('nested', ['id' => 'nested', 'fieldsets' => ['general' => $fieldset]]);
        $this->setEntityData($block, ['post' => ['title' => 'Stored title']]);
        self::assertSame('Stored title', $block->getFieldValue('title_ui'));
        self::assertSame(['title_ui'], array_keys($block->getSortedFields($fieldset)));
    }

    public function testGetSaveUrlRespectsDefinitionSetting(): void
    {
        $this->urlBuilder->method('getUrl')
            ->with('customer/group/save', $this->anything())
            ->willReturn('/admin/customer/group/save');

        $block = $this->buildBlock('customer_group_edit');

        $this->assertSame('/admin/customer/group/save', $block->getSaveUrl());
    }

    public function testGetBackUrlRespectsDefinitionSetting(): void
    {
        $this->urlBuilder->method('getUrl')
            ->with('customer/group/index', $this->anything())
            ->willReturn('/admin/customer/group/');

        $block = $this->buildBlock('customer_group_edit');

        $this->assertSame('/admin/customer/group/', $block->getBackUrl());
    }

    public function testGetDeleteUrlEmptyWhenNotConfiguredInFixture(): void
    {
        $this->request->method('getParam')->willReturn(null);
        $block = $this->buildBlockWithDefinition('customer_group_edit', [
            'id' => 'x',
            'settings' => [],
            'fieldsets' => [],
        ]);

        $this->assertSame('', $block->getDeleteUrl());
    }

    // =========================================================================
    // New-record data: the provider is asked, and its answer beats the defaults
    // =========================================================================

    /**
     * EavForm has always consulted the provider for a new record; this block did
     * not, so a provider written against that behaviour silently did nothing on
     * a simple form (a new admin user's `is_active` default, a rejected post's
     * restored values). Both blocks ask now.
     */
    public function testNewRecordAsksTheProviderWithANullId(): void
    {
        $this->request->method('getParam')->willReturn(null);
        $this->dataProviderResolver->expects($this->once())
            ->method('fetch')
            ->with('some.form', $this->anything(), ['entityId' => null])
            ->willReturn(['is_active' => '1']);

        $block = $this->buildBlockWithDefinition('new_record_form', [
            'id' => 'x',
            'dataSource' => ['provider' => 'some.form', 'config' => []],
            'settings' => [],
            'fieldsets' => [],
        ]);

        $this->assertSame(['is_active' => '1'], $block->getEntityData());
    }

    public function testProviderDataOverridesTheDefinitionDefaults(): void
    {
        $this->request->method('getParam')->willReturn(null);
        $this->dataProviderResolver->method('fetch')->willReturn(['status' => 'restored']);

        $block = $this->buildBlockWithDefinition('new_record_defaults', [
            'id' => 'x',
            'dataSource' => ['provider' => 'some.form', 'config' => []],
            'settings' => [],
            'fieldsets' => [
                'general' => ['fields' => [
                    'status' => ['type' => 'text', 'default' => 'from-json'],
                    'untouched' => ['type' => 'text', 'default' => 'kept'],
                ]],
            ],
        ]);

        $this->assertSame(
            ['status' => 'restored', 'untouched' => 'kept'],
            $block->getEntityData()
        );
    }

    public function testNewRecordWithoutAProviderStillGetsItsDefaults(): void
    {
        $this->request->method('getParam')->willReturn(null);
        $this->dataProviderResolver->expects($this->never())->method('fetch');

        $block = $this->buildBlockWithDefinition('new_record_no_provider', [
            'id' => 'x',
            'settings' => [],
            'fieldsets' => [
                'general' => ['fields' => ['status' => ['type' => 'text', 'default' => 'from-json']]],
            ],
        ]);

        $this->assertSame(['status' => 'from-json'], $block->getEntityData());
    }

    // =========================================================================
    // Per-record deletability (`_can_delete` in the entity data)
    // =========================================================================

    public function testIsDeletableDefaultsToTrueWhenTheProviderSaysNothing(): void
    {
        $block = $this->buildBlockWithDefinition('customer_group_edit', [
            'id' => 'x',
            'settings' => ['deleteUrl' => 'a/b/delete'],
            'fieldsets' => [],
        ]);
        $this->setEntityData($block, ['name' => 'Wholesale']);

        $this->assertTrue($block->isDeletable());
    }

    public function testDeleteConfirmNamesTheRecordWhenTheDefinitionSaysWhichField(): void
    {
        $block = $this->buildBlockWithDefinition('customer_group_edit', [
            'id' => 'x',
            'settings' => ['deleteUrl' => 'a/b/delete', 'deleteNameField' => 'title'],
            'fieldsets' => [],
        ]);
        $this->setEntityData($block, ['title' => 'Black Friday']);

        $this->assertSame('Delete "Black Friday"?', $block->getDeleteConfirmTitle());
    }

    public function testDeleteConfirmStaysGenericWithoutANameField(): void
    {
        $block = $this->buildBlockWithDefinition('customer_group_edit', [
            'id' => 'x',
            'settings' => ['deleteUrl' => 'a/b/delete'],
            'fieldsets' => [],
        ]);
        $this->setEntityData($block, ['title' => 'Black Friday']);

        $this->assertSame('Delete this item?', $block->getDeleteConfirmTitle());
    }

    public function testDeleteUrlIsBuiltWhenTheRecordIsDeletable(): void
    {
        $this->request->method('getParam')->willReturn('7');
        $this->urlBuilder->method('getUrl')->willReturn('/admin/a/b/delete/id/7/');

        $block = $this->buildBlockWithDefinition('customer_group_edit', [
            'id' => 'x',
            'settings' => ['deleteUrl' => 'a/b/delete'],
            'fieldsets' => [],
        ]);
        $this->setEntityData($block, ['_can_delete' => true]);

        $this->assertSame('/admin/a/b/delete/id/7/', $block->getDeleteUrl());
    }

    /**
     * The shell renders no Delete button when the URL is empty, so dropping it
     * here is what hides the button — this is the whole mechanism.
     */
    public function testDeleteUrlIsEmptyWhenTheProviderSaysTheRecordCannotBeDeleted(): void
    {
        $this->request->method('getParam')->willReturn('1');
        $this->urlBuilder->expects($this->never())->method('getUrl');

        $block = $this->buildBlockWithDefinition('customer_group_edit', [
            'id' => 'x',
            'settings' => ['deleteUrl' => 'a/b/delete'],
            'fieldsets' => [],
        ]);
        $this->setEntityData($block, ['_can_delete' => false]);

        $this->assertFalse($block->isDeletable());
        $this->assertSame('', $block->getDeleteUrl());
    }

    /**
     * Only an explicit `false` hides it. A provider that returns a truthy-ish
     * or missing value must not accidentally disable delete for a whole form,
     * which is the failure direction that would look like D9 all over again.
     */
    public function testOnlyExplicitFalseHidesDelete(): void
    {
        $this->request->method('getParam')->willReturn('7');
        $this->urlBuilder->method('getUrl')->willReturn('/admin/a/b/delete/id/7/');

        foreach ([null, 0, '', '0', 'no'] as $notFalse) {
            $this->definitionResolver = $this->createMock(DefinitionResolverInterface::class);
            $block = $this->buildBlockWithDefinition('customer_group_edit_' . var_export($notFalse, true), [
                'id' => 'x',
                'settings' => ['deleteUrl' => 'a/b/delete'],
                'fieldsets' => [],
            ]);
            $this->setEntityData($block, ['_can_delete' => $notFalse]);

            $this->assertTrue(
                $block->isDeletable(),
                'Expected ' . var_export($notFalse, true) . ' not to hide the Delete button'
            );
        }
    }

    public function testGetFormKeyDelegates(): void
    {
        $this->formKey->expects($this->once())->method('getFormKey')->willReturn('FK_XYZ');

        $block = $this->buildBlock('customer_group_edit');

        $this->assertSame('FK_XYZ', $block->getFormKey());
    }

    // =========================================================================
    // product_edit fixture (layout tree path)
    // =========================================================================

    public function testLayoutTreeIsFlattenedIntoMarkersAndSections(): void
    {
        $block = $this->buildBlock('product_edit');

        $nodes = $block->getRenderableNodes();

        // Layout is row > two columns > two sections
        // Expected order: row_start(cols=2), main_section, col_break, sidebar_section, row_end
        $markers = [];
        $sections = [];
        foreach ($nodes as $node) {
            if (isset($node['__marker'])) {
                $markers[] = $node['__marker'];
            } elseif (isset($node['id'])) {
                $sections[] = $node['id'];
            }
        }

        $this->assertSame(['row_start', 'col_break', 'row_end'], $markers);
        $this->assertSame(['main', 'sidebar'], $sections);
    }

    public function testLayoutSectionResolvesFieldReferences(): void
    {
        $block = $this->buildBlock('product_edit');

        $nodes = $block->getRenderableNodes();
        $mainSection = $nodes[1] ?? null;

        $this->assertIsArray($mainSection);
        $this->assertSame('main', $mainSection['id']);
        $this->assertArrayHasKey('fields', $mainSection);
        $this->assertSame(['sku', 'name'], array_keys($mainSection['fields']));
    }

    public function testLayoutSectionCollectsSnippetRenderers(): void
    {
        $block = $this->buildBlock('product_edit');

        $nodes = $block->getRenderableNodes();
        $sidebar = $nodes[3] ?? null;

        $this->assertIsArray($sidebar);
        $this->assertSame('sidebar', $sidebar['id']);
        $this->assertContains('snippet.status_badge', $sidebar['renderers']);
    }

    public function testGetFieldOptionsReturnsInlineArrayWhenProvided(): void
    {
        $block = $this->buildBlock('product_edit');

        $options = $block->getFieldOptions([
            'options' => [
                ['value' => '1', 'label' => 'Yes'],
                ['value' => '0', 'label' => 'No'],
            ],
        ]);

        $this->assertCount(2, $options);
        $this->assertSame('Yes', $options[0]['label']);
    }

    public function testGetFieldOptionsReturnsEmptyWhenNoSource(): void
    {
        $block = $this->buildBlock('product_edit');

        $this->assertSame([], $block->getFieldOptions(['type' => 'text']));
    }

    // =========================================================================
    // Section rendering
    // =========================================================================

    public function testRenderSectionReturnsEmptyStringForNoRenderers(): void
    {
        $block = $this->buildBlock('customer_group_edit');

        $this->assertSame('', $block->renderSection([]));
    }

    public function testRenderSectionReturnsEmptyWhenUnknownRenderer(): void
    {
        $block = $this->buildBlock('customer_group_edit');

        $this->assertSame('', $block->renderSection(['renderers' => ['not-a-snippet-or-template']]));
    }

    public function testTranslatePassthroughReturnsString(): void
    {
        $block = $this->buildBlock('customer_group_edit');

        $this->assertIsString($block->translate('Hello'));
    }

    public function testIsAllowedDelegatesToDefinitionAccessControl(): void
    {
        $denyingControl = $this->createStub(DefinitionAccessControl::class);
        $denyingControl->method('isAllowed')->willReturn(false);

        $block = $this->buildBlockWithDefinitionAndAccessControl('customer_group_edit', $denyingControl);

        $this->assertFalse($block->isAllowed());
    }

    // =========================================================================
    // Helpers
    // =========================================================================

    private function buildBlock(string $fixtureName): Form
    {
        $definition = $this->loadFixture($fixtureName . '.json');
        return $this->buildBlockWithDefinition($fixtureName, $definition);
    }

    private function buildBlockWithDefinitionAndAccessControl(
        string $fixtureName,
        DefinitionAccessControl $accessControl
    ): Form {
        $definition = $this->loadFixture($fixtureName . '.json');

        $this->definitionResolver->method('resolve')
            ->with('form', $fixtureName)
            ->willReturn($definition);

        $escaper = $this->createStub(Escaper::class);
        $escaper->method('escapeHtml')->willReturnArgument(0);
        $escaper->method('escapeHtmlAttr')->willReturnArgument(0);

        $formDefinitionNormalizer = $this->createStub(FormDefinitionNormalizer::class);
        $formDefinitionNormalizer->method('normalize')->willReturnArgument(0);

        $helper = new UnitObjectManagerHelper($this);

        return $helper->getObject(Form::class, [
            'context' => $this->context,
            'definitionResolver' => $this->definitionResolver,
            'dataProviderResolver' => $this->dataProviderResolver,
            'optionSourceResolver' => $this->optionSourceResolver,
            'formKey' => $this->formKey,
            'fieldNamer' => new FieldNamer(),
            'fieldsetLayoutBuilder' => new FieldsetLayoutBuilder(),
            'hiddenInputResolver' => new HiddenInputResolver(),
            'layoutNodeFlattener' => new LayoutNodeFlattener(),
            'sectionRenderer' => new SectionRenderer(
                $this->snippetResolver,
                new PhtmlRenderer(),
                $escaper,
                new SnippetViewModelRegistry($this->createStub(ObjectManagerInterface::class))
            ),
            'formDefinitionNormalizer' => $formDefinitionNormalizer,
            'definitionAccessControl' => $accessControl,
            'data' => ['form_id' => $fixtureName],
        ]);
    }

    /**
     * `settings.hiddenInputs` is how a form posts a value the record does not
     * carry as a field. `EavForm` has always honoured it and this block did
     * not, which is D12's rule again: an extension point in one half of a pair
     * is a coincidence. Newsletter queue creation is what it cost — core reads
     * `template_id` from the request to know which template is being queued,
     * the value exists only on the GET, and without it the INSERT died on a
     * foreign key.
     */
    public function testHiddenInputsFromTheRequestArePostedAsHiddenFields(): void
    {
        $this->request->method('getParam')->willReturnCallback(
            static fn (string $name): mixed => $name === 'template_id' ? '7' : null
        );

        $block = $this->buildBlockWithDefinition('newsletter_queue_edit', [
            'id' => 'newsletter_queue_edit',
            'settings' => ['hiddenInputs' => ['template_id' => 'template_id']],
        ]);

        $this->assertSame('7', $block->getHiddenRouteFields()['template_id'] ?? null);
    }

    /**
     * A static `hiddenFields` value is a more explicit statement of intent than
     * a source expression, so it wins a name collision.
     */
    public function testAStaticHiddenFieldBeatsADeclaredHiddenInput(): void
    {
        $this->request->method('getParam')->willReturn('from-request');

        $block = $this->buildBlockWithDefinition('collide', [
            'id' => 'collide',
            'hiddenFields' => ['store_type' => 'website'],
            'settings' => ['hiddenInputs' => ['store_type' => 'store_type']],
        ]);

        $this->assertSame('website', $block->getHiddenRouteFields()['store_type'] ?? null);
    }

    /**
     * @param array<string, mixed> $definition
     */
    private function buildBlockWithDefinition(string $formId, array $definition): Form
    {
        $this->definitionResolver->method('resolve')
            ->with('form', $formId)
            ->willReturn($definition);

        $helper = new UnitObjectManagerHelper($this);

        $escaper = $this->createStub(Escaper::class);
        $escaper->method('escapeHtml')->willReturnArgument(0);
        $escaper->method('escapeHtmlAttr')->willReturnArgument(0);

        $formDefinitionNormalizer = $this->createStub(FormDefinitionNormalizer::class);
        $formDefinitionNormalizer->method('normalize')->willReturnArgument(0);

        return $helper->getObject(Form::class, [
            'context' => $this->context,
            'definitionResolver' => $this->definitionResolver,
            'dataProviderResolver' => $this->dataProviderResolver,
            'optionSourceResolver' => $this->optionSourceResolver,
            'formKey' => $this->formKey,
            'fieldNamer' => new FieldNamer(),
            'fieldsetLayoutBuilder' => new FieldsetLayoutBuilder(),
            'hiddenInputResolver' => new HiddenInputResolver(),
            'layoutNodeFlattener' => new LayoutNodeFlattener(),
            'sectionRenderer' => new SectionRenderer(
                $this->snippetResolver,
                new PhtmlRenderer(),
                $escaper,
                new SnippetViewModelRegistry($this->createStub(ObjectManagerInterface::class))
            ),
            'formDefinitionNormalizer' => $formDefinitionNormalizer,
            'definitionAccessControl' => $this->definitionAccessControl,
            'data' => ['form_id' => $formId],
        ]);
    }

    /**
     * Seed the block's memoised entity data, so a test can stand in for a
     * provider without wiring the resolver.
     *
     * @param array<string, mixed> $data
     */
    private function setEntityData(Form $block, array $data): void
    {
        $prop = new \ReflectionProperty($block, 'entityData');
        $prop->setValue($block, $data);
    }

    /**
     * @return array<string, mixed>
     */
    private function loadFixture(string $name): array
    {
        $raw = file_get_contents(__DIR__ . '/../_fixtures/' . $name);
        if ($raw === false) {
            $this->fail('Unable to load fixture: ' . $name);
        }

        /** @var array<string, mixed> $decoded */
        $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);

        return $decoded;
    }
}
