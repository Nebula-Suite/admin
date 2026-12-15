<?php

declare(strict_types=1);

namespace Nebula\Component\Test\Unit;

use JsonSchema\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * `component.schema.json` has to accept the reference shapes the estate actually stores, and
 * still reject the ones that would produce a silently wrong export.
 *
 * WHY THIS TEST EXISTS. The shape was specified from an assumed example — `block_id` declared
 * as a `cms_block` reference — and `block_id` is not one. It is the HTML id attribute, on 20 of
 * the 23 shipped components. A schema loose enough to wave that through is worth nothing here,
 * because the failure it causes is invisible: an export that rewrites an anchor id into a block
 * identifier still validates, still imports, and quietly breaks every anchor link on the page.
 * So the cases below assert both directions.
 *
 * The reference kinds the shipped components really hold, read from their JSON on 2026-09-12:
 *   - block.identifier                a block identifier string, portable as stored
 *   - product_carousel.category_id    a numeric category id, scalar
 *   - category_carousel.categories    a LIST of category ids — hence `many`
 *   - image.image                     a media path
 */
final class ComponentReferenceSchemaTest extends TestCase
{
    private object $schema;

    protected function setUp(): void
    {
        $path = __DIR__ . '/../../schemas/component.schema.json';
        if (!is_readable($path)) {
            self::markTestSkipped('component.schema.json not reachable from the test path.');
        }
        $this->schema = json_decode((string) file_get_contents($path), false, 512, JSON_THROW_ON_ERROR);
    }

    /** @return array<string, array{0: bool, 1: string}> */
    public static function references(): array
    {
        return [
            // ── shapes the estate really stores ────────────────────────────────────────
            'a scalar id reference' =>
                [true, '"category_id":{"type":"catalog_category","match":"url_key"}'],
            'an identifier that is already portable' =>
                [true, '"identifier":{"type":"cms_block","match":"identifier"}'],
            'a media path' =>
                [true, '"image":{"type":"media","match":"path"}'],
            'a list-valued picker' =>
                [true, '"categories":{"type":"catalog_category","match":"url_key","many":true}'],
            'many stated explicitly false' =>
                [true, '"category_id":{"type":"catalog_product","match":"sku","many":false}'],

            // ── shapes that must not pass ──────────────────────────────────────────────
            'type without match' =>
                [false, '"category_id":{"type":"catalog_category"}'],
            'match without type' =>
                [false, '"category_id":{"match":"url_key"}'],
            'an unknown key, which is how a typo becomes a silent no-op' =>
                [false, '"category_id":{"type":"catalog_category","match":"url_key","matches":"sku"}'],
            'many as a string' =>
                [false, '"category_id":{"type":"catalog_category","match":"url_key","many":"yes"}'],
            'a type that is not a lowercase alias' =>
                [false, '"category_id":{"type":"Catalog\\\\Category","match":"url_key"}'],
            'a bare string instead of a declaration' =>
                [false, '"category_id":"catalog_category"'],
        ];
    }

    #[DataProvider('references')]
    public function testTheSchemaAcceptsOnlyWhatAnExporterCanAct(bool $shouldPass, string $reference): void
    {
        $json = sprintf(
            '{"name":"thing","label":"Thing","fields":{"content":{"category_id":{"label":"Category"}}},'
            . '"references":{%s}}',
            $reference
        );

        $validator = new Validator();
        $data      = json_decode($json, false, 512, JSON_THROW_ON_ERROR);
        $validator->validate($data, $this->schema, 0);

        self::assertSame(
            $shouldPass,
            $validator->isValid(),
            $shouldPass
                ? 'should validate: ' . $reference
                : 'should have been rejected: ' . $reference
        );
    }

    /**
     * The schema's key pattern is decorative under the library, and this records that
     * rather than assuming it.
     *
     * The measured mechanism (#172, on 6.11.0): the library's default mode uses its legacy
     * constraint chain, which contains no `propertyNames` constraint under ANY draft, so
     * the keyword is read, matched by nothing, and silently succeeds. The per-draft sets
     * that do implement it (06, 07, 2019-09) only engage in CHECK_MODE_STRICT, where our
     * 2020-12 declaration throws instead. #172 settled on enforcing every declared pattern
     * in PHP: KeyNameValidator reads the schemas' own `propertyNames` and the lint applies
     * it, with the pre-existing violations ledgered in key-name-baseline.json.
     *
     * This test stays as the record that the LIBRARY still rejects nothing here: if it
     * starts failing, the library learned `propertyNames` in default mode and the PHP
     * enforcement can be reconsidered. Do not delete it.
     */
    public function testTheSchemaDoesNotEnforceKeyPatternsAndTheValidatorHasTo(): void
    {
        $validator = new Validator();
        $data      = json_decode(
            '{"name":"thing","label":"Thing","fields":{"content":{"title":{"label":"Title"}}},'
            . '"references":{"Category-Id":{"type":"catalog_category","match":"url_key"}}}',
            false,
            512,
            JSON_THROW_ON_ERROR
        );
        $validator->validate($data, $this->schema, 0);

        self::assertTrue($validator->isValid(), 'propertyNames does not dispatch under the declared draft; ReferenceValidator covers it');
    }

    public function testReferencesAreOptional(): void
    {
        $validator = new Validator();
        $data      = json_decode(
            '{"name":"thing","label":"Thing","fields":{"content":{"title":{"label":"Title"}}}}',
            false,
            512,
            JSON_THROW_ON_ERROR
        );
        $validator->validate($data, $this->schema, 0);

        self::assertTrue($validator->isValid(), 'every component shipped today declares no references');
    }
}
