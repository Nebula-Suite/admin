<?php

declare(strict_types=1);

namespace Nebula\Form\Test\Unit\Model\Field;

use Magento\Catalog\Model\ResourceModel\Eav\Attribute;
use Magento\Framework\Config\DataInterface;
use Magento\Framework\Config\DataInterfaceFactory;
use Magento\Framework\Escaper;
use Nebula\Form\Block\EavForm;
use Nebula\Form\Model\Field\FieldNote;
use PHPUnit\Framework\TestCase;

/**
 * A module's `notice` for a category or product field reaches Nebula's form, and a field can show where
 * on the storefront it lands.
 */
class FieldNoteTest extends TestCase
{
    private function fieldNote(): FieldNote
    {
        $field = static fn (string $notice): array => ['arguments' => ['data' => ['config' => ['notice' => $notice]]]];
        $config = $this->createStub(DataInterface::class);
        $config->method('get')->willReturn(['children' => [
            'content' => ['children' => [
                'nebula_grid_promo_position' => $field('The band follows this many rows of products.'),
                'description' => $field('Keyboard shortcut to activate editor help'),
            ]],
        ]]);
        $factory = $this->createStub(DataInterfaceFactory::class);
        $factory->method('create')->willReturn($config);

        $escaper = $this->createStub(Escaper::class);
        $escaper->method('escapeHtml')->willReturnCallback(static fn ($value) => htmlspecialchars((string) $value));
        $escaper->method('escapeHtmlAttr')->willReturnCallback(static fn ($value) => htmlspecialchars((string) $value));
        $escaper->method('escapeJs')->willReturnCallback(static fn ($value) => (string) $value);

        return new FieldNote($factory, $escaper, ['catalog_category' => 'category_form']);
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function text(string $code, string $attributeNote = '', array $overrides = [], string $entity = 'catalog_category'): string
    {
        $form = $this->createStub(EavForm::class);
        $form->method('getEntityTypeCode')->willReturn($entity);
        $attribute = $this->createStub(Attribute::class);
        $attribute->method('getNote')->willReturn($attributeNote);

        return $this->fieldNote()->text($form, $code, $attribute, $overrides);
    }

    public function testTheUiComponentNoticeIsTheNote(): void
    {
        self::assertSame('The band follows this many rows of products.', $this->text('nebula_grid_promo_position', 'EAV note'));
    }

    public function testTheAttributeNoteIsTheFallback(): void
    {
        self::assertSame('EAV note', $this->text('nebula_grid_promo_block', 'EAV note'));
        self::assertSame('EAV note', $this->text('nebula_grid_promo_position', 'EAV note', [], 'catalog_product'));
    }

    public function testADefinitionNoteWinsAndAnEmptyOneSilencesTheNotice(): void
    {
        self::assertSame('Own words', $this->text('description', '', ['note' => 'Own words']));
        self::assertSame('', $this->text('description', 'EAV note', ['note' => '']));
    }

    public function testThePlacementMarksOneCardAndCarriesItsCaption(): void
    {
        $html = $this->fieldNote()->html('A note', [
            'caption' => 'In place of a <card>',
            'rows' => [['kind' => 'heading'], ['kind' => 'cards', 'mark' => 2], ['kind' => 'script']],
        ], 'nebula-eav-tile');

        self::assertStringStartsWith('<p class="nebula-form-row__note">A note</p>', $html);
        self::assertStringContainsString('aria-describedby="nebula-eav-tile-placement"', $html);
        self::assertStringContainsString('role="tooltip" id="nebula-eav-tile-placement"', $html);
        self::assertStringContainsString('r.bottom + 6 + t.offsetHeight > innerHeight', $html);
        self::assertStringContainsString(':class="{ \'is-open\': open }"', $html);
        self::assertStringContainsString(
            '<div class="nebula-placement__cards"><span></span><span></span><span class="is-marked"></span><span></span></div>',
            $html
        );
        self::assertStringContainsString('In place of a &lt;card&gt;', $html);
        self::assertStringNotContainsString('script', $html);
    }

    public function testTheSchematicDrawsInlineWithItsTitleAndCaption(): void
    {
        $html = $this->fieldNote()->schematic([
            'title' => 'Promo <band>',
            'caption' => 'After the second row',
            'rows' => [['kind' => 'cards'], ['kind' => 'band', 'mark' => true]],
        ]);

        self::assertStringStartsWith('<figure class="nebula-placement-figure">', $html);
        self::assertStringContainsString('<div class="nebula-placement__band is-marked"></div>', $html);
        self::assertStringContainsString('<strong class="nebula-placement__title">Promo &lt;band&gt;</strong>', $html);
        self::assertStringContainsString('<span class="nebula-placement__caption">After the second row</span>', $html);
        self::assertStringNotContainsString('tooltip', $html);
        self::assertSame('', $this->fieldNote()->schematic(['title' => 'Empty', 'rows' => [['kind' => 'iframe']]]));
    }

    public function testAPlacementNamingASlotOpensTheOverviewInstead(): void
    {
        $html = $this->fieldNote()->html('', ['slot' => 'grid_band', 'rows' => [['kind' => 'band', 'mark' => true]]], 'f');

        $this->assertStringContainsString('popovertarget="nebula-page-overview"', $html);
        $this->assertStringContainsString('grid_band', $html);
        $this->assertStringNotContainsString('role="tooltip"', $html);
    }

    public function testTheOverviewLabelsItsSlotsAndStartsANewPage(): void
    {
        $html = $this->fieldNote()->overview([
            ['id' => 'title', 'label' => 'Title', 'kind' => 'heading'],
            ['label' => 'Products', 'kind' => 'cards'],
            ['label' => 'Details', 'kind' => 'media', 'page' => 'Product page'],
            ['id' => 'odd', 'kind' => 'unknown'],
        ], 'Category page');

        $this->assertStringStartsWith('<div class="nebula-page-overview" id="nebula-page-overview" popover role="dialog"', $html);
        $this->assertStringContainsString('popovertargetaction="hide"', $html);
        $this->assertSame(2, substr_count($html, 'nebula-page-overview__page"'));
        $this->assertSame(1, substr_count($html, ' data-slot="'));
        $this->assertStringContainsString('<h3 class="nebula-page-overview__heading">Product page</h3>', $html);
        $this->assertStringNotContainsString('odd', $html);
        $this->assertSame('', $this->fieldNote()->overview([['kind' => 'unknown']], 'Category page'));
    }

    public function testAPlacementWithoutKnownRowsRendersNothing(): void
    {
        self::assertSame('', $this->fieldNote()->html('', ['rows' => [['kind' => 'iframe']]], 'x'));
        self::assertSame('', $this->fieldNote()->html('', null, 'x'));
    }
}
