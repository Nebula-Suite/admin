<?php

declare(strict_types=1);

namespace Nebula\Component\Test\Unit;

use JsonSchema\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * `grid.schema.json` has to know the difference between a BASE definition and an OVERLAY.
 *
 * WHY THIS TEST EXISTS. On 2026-08-25 `bin/magento nebula:lint` reported 14 errors across
 * three files — every one of them an email template listing, and every one of them false.
 * The schema was stricter than the engine in two ways, and acting on either report would
 * have shipped a regression:
 *
 *   1. It forbade `id` on a row action ("The property id is not defined and the definition
 *      does not allow additional properties"). But Model\Definition\Merger merges a
 *      sequential array BY ID when the entries carry one, and REPLACES the base array
 *      outright when they do not. The email template listing depends on that: the free
 *      content pack contributes `edit`, Pro's overlay contributes `open_in_builder`, and
 *      both survive only because the ids line up. Deleting the ids — the obvious reading of
 *      that error — silently removes Edit from the grid.
 *
 *   2. It demanded `label`, `position`, a `type`-or-`renderer`, and an addButton `label` on
 *      every column and button it saw, including ones inside an OVERLAY, where a column is
 *      a partial patch onto the base's column of the same id and those keys already exist.
 *
 * A schema that accepts everything is worth nothing, so the cases below assert BOTH
 * directions: the shapes the estate really ships must pass, and every rule that was relaxed
 * must still reject what it was there to reject.
 */
final class GridSchemaOverlayTest extends TestCase
{
    private object $schema;

    protected function setUp(): void
    {
        $path = __DIR__ . '/../../schemas/grid.schema.json';
        if (!is_readable($path)) {
            self::markTestSkipped('grid.schema.json not reachable from the test path.');
        }
        $this->schema = json_decode((string) file_get_contents($path), false, 512, JSON_THROW_ON_ERROR);
    }

    /** @return array<string, array{0: bool, 1: string}> */
    public static function definitions(): array
    {
        /*
         * A real minimal base. The first draft used `{"type":"table","table":"t"}`, which the
         * schema rejects outright — so every "base: ..." case below was failing for THAT
         * reason and would have passed with the defect present. The provider alias is what
         * dataSource actually requires.
         */
        $base = '"id":"g","dataSource":{"provider":"email.template.grid"}';

        return [
            // ── the shapes the estate actually ships ────────────────────────────────
            'base: a complete column' => [true, '{' . $base . ',"columns":{"a":{"label":"A","position":1,"type":"text"}}}'],
            'overlay: a column patching only its actions' => [true,
                '{"columns":{"actions":{"actions":[{"id":"open_in_builder","label":"Open","url":"a/b"}]}}}'],
            'overlay: an addButton re-pointing only the url' => [true, '{"settings":{"addButton":{"url":"a/b"}}}'],
            'base: an action carrying the merge id' => [true,
                '{' . $base . ',"columns":{"actions":{"label":"","position":999,"type":"actions",'
                . '"actions":[{"id":"edit","label":"Edit","url":"a/b"}]}}}'],

            // ── still rejected: base definitions are the whole truth ────────────────
            'base: column with no label' => [false, '{' . $base . ',"columns":{"a":{"position":1,"type":"text"}}}'],
            'base: column with no position' => [false, '{' . $base . ',"columns":{"a":{"label":"A","type":"text"}}}'],
            'base: column that never says how it renders' => [false, '{' . $base . ',"columns":{"a":{"label":"A","position":1}}}'],
            'base: addButton with no label' => [false,
                '{' . $base . ',"columns":{"a":{"label":"A","position":1,"type":"text"}},"settings":{"addButton":{"url":"a/b"}}}'],

            // ── still rejected everywhere, base or overlay ──────────────────────────
            'base: type and renderer are mutually exclusive' => [false,
                '{' . $base . ',"columns":{"a":{"label":"A","position":1,"type":"text","renderer":"snippet.x"}}}'],
            'overlay: type and renderer are mutually exclusive here too' => [false,
                '{"columns":{"a":{"type":"text","renderer":"snippet.x"}}}'],
            'action id must be a merge key, not free text' => [false,
                '{"columns":{"actions":{"actions":[{"id":"Bad-Id","label":"E","url":"a/b"}]}}}'],
            'action still needs a url' => [false, '{"columns":{"actions":{"actions":[{"id":"edit","label":"E"}]}}}'],
            'action still rejects an unknown property' => [false,
                '{"columns":{"actions":{"actions":[{"id":"edit","label":"E","url":"a/b","bogus":1}]}}}'],
            'an overlay must not claim an id of its own' => [false, '{"id":"g","columns":{"a":{"type":"text"}}}'],
        ];
    }

    #[DataProvider('definitions')]
    public function testSchemaAcceptsWhatShipsAndRejectsWhatItShould(bool $shouldPass, string $json): void
    {
        // Assigned first: Validator::validate() takes its subject BY REFERENCE, so passing a
        // function call straight in raises "Only variables should be passed by reference".
        $document = json_decode($json, false, 512, JSON_THROW_ON_ERROR);
        $validator = new Validator();
        $validator->validate($document, $this->schema);

        self::assertSame(
            $shouldPass,
            $validator->isValid(),
            $shouldPass
                ? 'Expected valid, got: ' . implode('; ', array_column($validator->getErrors(), 'message'))
                : 'Expected the schema to reject this, and it did not.'
        );
    }

    /**
     * The two real files whose disagreement started this. Read from disk rather than
     * inlined, so the test fails if either shape drifts back.
     */
    public function testTheRealEmailTemplateListingsValidate(): void
    {
        $files = [
            'base (NebulaTheme)' => __DIR__ . '/../../../module-nebula-theme/view/adminhtml/grid/email_template_listing.json',
            'overlay (NebulaEmailTemplateEditor)' => __DIR__ . '/../../../module-nebula-email-template-editor/view/adminhtml/grid/email_template_listing.json',
        ];

        foreach ($files as $label => $path) {
            if (!is_readable($path)) {
                self::markTestSkipped($label . ' not reachable from the test path.');
            }
            $document = json_decode((string) file_get_contents($path), false, 512, JSON_THROW_ON_ERROR);
            $validator = new Validator();
            $validator->validate($document, $this->schema);
            self::assertTrue(
                $validator->isValid(),
                $label . ' failed schema validation: ' . implode('; ', array_column($validator->getErrors(), 'message'))
            );
        }
    }
}
