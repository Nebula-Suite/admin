<?php

declare(strict_types=1);

namespace Nebula\Component\Test\Unit\Model\Component;

use PHPUnit\Framework\TestCase;
use Nebula\Component\Model\Component\KeyNameValidator;

/**
 * Every case here loads the REAL schema files, because the validator's contract is
 * "enforce what the schema declares", not "enforce a pattern of its own". One case per
 * declared `propertyNames` location doubles as a drift guard: delete or rename a
 * declaration in a schema and the case for it stops rejecting, which fails the test.
 *
 * The pattern-variance cases are the ones that prove reading the schema matters:
 * fieldset keys allow dashes where field keys do not, and appearance keys allow
 * dashes but not underscores. A single hand-copied pattern gets at least one wrong.
 */
class KeyNameValidatorTest extends TestCase
{
    private KeyNameValidator $validator;

    /** @var array<string, \stdClass> */
    private array $schemas = [];

    protected function setUp(): void
    {
        $this->validator = new KeyNameValidator();
        foreach (['component', 'form', 'eav-form', 'grid'] as $name) {
            $raw = (string) file_get_contents(__DIR__ . '/../../../../schemas/' . $name . '.schema.json');
            $this->schemas[$name] = json_decode($raw, false, 512, JSON_THROW_ON_ERROR);
        }
    }

    /** @return array<string, \stdClass> the cross-document map LintCommand passes */
    private function documents(): array
    {
        return [
            'file://nebula/form.v1.json' => $this->schemas['form'],
            'https://nebula.qoliber.dev/schemas/form.v1.json' => $this->schemas['form'],
        ];
    }

    public function testFieldsetKeyMayCarryADashButFieldKeyMayNot(): void
    {
        $definition = [
            'id' => 'x',
            'fieldsets' => [
                'general-info' => ['label' => 'ok dash', 'fields' => ['Bad-Field' => ['label' => 'x']]],
            ],
        ];

        $errors = $this->validator->validate($definition, $this->schemas['form'], $this->documents());

        self::assertCount(1, $errors, implode("\n", $errors));
        self::assertStringContainsString('[#/fieldsets/general-info/fields] key "Bad-Field"', $errors[0]);
    }

    public function testFieldsetKeyWithACapitalIsRejected(): void
    {
        $definition = ['id' => 'x', 'fieldsets' => ['General' => ['label' => 'x']]];

        $errors = $this->validator->validate($definition, $this->schemas['form'], $this->documents());

        self::assertCount(1, $errors, implode("\n", $errors));
        self::assertStringContainsString('[#/fieldsets] key "General"', $errors[0]);
    }

    public function testEavFormReachesTheFieldsetRulesThroughTheCrossDocumentRef(): void
    {
        $definition = ['id' => 'x', 'type' => 'eav', 'fieldsets' => ['Bad Key' => ['label' => 'x']]];

        $errors = $this->validator->validate($definition, $this->schemas['eav-form'], $this->documents());

        self::assertCount(1, $errors, implode("\n", $errors));
        self::assertStringContainsString('key "Bad Key"', $errors[0]);
    }

    public function testGridColumnKeyIsChecked(): void
    {
        $definition = ['id' => 'x', 'columns' => ['Created-At' => ['label' => 'x']]];

        $errors = $this->validator->validate($definition, $this->schemas['grid'], $this->documents());

        self::assertCount(1, $errors, implode("\n", $errors));
        self::assertStringContainsString('[#/columns] key "Created-At"', $errors[0]);
    }

    public function testGridEditableExtraFieldKeyIsChecked(): void
    {
        $definition = [
            'id' => 'x',
            'columns' => ['name' => ['label' => 'x']],
            'editable' => ['extraFields' => ['Bad-Key' => []]],
        ];

        $errors = $this->validator->validate($definition, $this->schemas['grid'], $this->documents());

        self::assertCount(1, $errors, implode("\n", $errors));
        self::assertStringContainsString('extraFields] key "Bad-Key"', $errors[0]);
    }

    public function testComponentReferenceKeyIsChecked(): void
    {
        $definition = ['name' => 'x', 'references' => ['Category-Id' => ['type' => 'x']]];

        $errors = $this->validator->validate($definition, $this->schemas['component'], $this->documents());

        self::assertNotEmpty($errors);
        self::assertStringContainsString('[#/references] key "Category-Id"', implode("\n", $errors));
    }

    public function testComponentFieldMapAndConditionMapKeysAreChecked(): void
    {
        $definition = [
            'name' => 'x',
            'fields' => ['content' => ['Bad-Key' => ['label' => 'x']]],
        ];

        $errors = $this->validator->validate($definition, $this->schemas['component'], $this->documents());

        self::assertNotEmpty($errors, 'The fieldMap propertyNames rule did not run.');
        self::assertStringContainsString('key "Bad-Key"', implode("\n", $errors));
    }

    /**
     * The only shipped schema carrying a dash-allowing, underscore-rejecting
     * `propertyNames` pattern was `pagebuilder-content-type.schema.json`, removed with the
     * registry it described. The rule it exercised is the validator's, not that schema's, so
     * the pattern is declared here rather than loaded. Without this the underscore direction
     * has no coverage at all: every remaining schema either rejects dashes or accepts both.
     */
    public function testAppearanceKeyAllowsDashesButNotUnderscores(): void
    {
        $schema = json_decode(
            (string) json_encode([
                'type' => 'object',
                'properties' => [
                    'appearances' => [
                        'type' => 'object',
                        'propertyNames' => ['pattern' => '^[a-z][a-z0-9-]*$'],
                    ],
                ],
            ]),
            false,
            512,
            JSON_THROW_ON_ERROR
        );

        $definition = [
            'name' => 'x',
            'appearances' => ['full-width' => [], 'full_width' => []],
        ];

        $errors = $this->validator->validate($definition, $schema, $this->documents());

        self::assertCount(1, $errors, implode("\n", $errors));
        self::assertStringContainsString('key "full_width"', $errors[0]);
    }

    public function testACleanDefinitionProducesNoErrors(): void
    {
        $definition = [
            'id' => 'x',
            'fieldsets' => [
                'general' => ['label' => 'x', 'fields' => ['title' => ['label' => 'x'], 'url_key2' => []]],
            ],
        ];

        self::assertSame(
            [],
            $this->validator->validate($definition, $this->schemas['form'], $this->documents())
        );
    }

    public function testAnUnresolvableRefIsSkippedRatherThanFatal(): void
    {
        $schema = json_decode('{"properties":{"thing":{"$ref":"https://nowhere.example/x.json#/$defs/y"}}}');

        self::assertSame(
            [],
            $this->validator->validate(['thing' => ['Any-Key' => 1]], $schema, [])
        );
    }
}
