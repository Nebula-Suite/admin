<?php

declare(strict_types=1);

namespace Nebula\Form\Test\Unit\Model;

use Magento\Framework\ObjectManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Nebula\Form\Api\V1\FieldValidatorInterface;
use Nebula\Form\Model\Validator;

/**
 * Server-side validation for a submitted Nebula form.
 *
 * The reason this file exists: the validator understood `fieldsets` and nothing else, so a form
 * that declares its fields as a `layout` tree was saved with no server-side validation whatever
 * while its client-side rules still ran. That is the failure mode worth a test rather than a
 * comment — a rule that is enforced in the browser and nowhere else looks enforced from every
 * angle except the one an attacker uses.
 *
 * `AllowedFieldsCollector` had the mirror-image hole, and the pair is why neither showed: the two
 * halves of one save path each read the half of the schema the other ignored. Both dialects are
 * covered here, including the collision between them.
 */
class ValidatorTest extends TestCase
{
    #[DataProvider('invalidNumericValues')]
    public function testNumericRuleCannotBeBypassed(mixed $value, array $rules): void
    {
        $definition = ['fieldsets' => ['general' => ['fields' => ['price' => ['validation' => $rules]]]]];
        self::assertArrayHasKey('price', $this->validator()->validate(['price' => $value], $definition));
    }

    public static function invalidNumericValues(): array
    {
        return [
            ['not-a-number', ['number' => true, 'min' => 1]],
            ['12garbage', ['min' => 1]], [true, ['number' => true]],
            [['1'], ['number' => true]], ['INF', ['number' => true]],
            ['1e999', ['number' => true]], ['1.75', ['integer' => true]],
            ['-1', ['digits' => true]], [[], ['required' => true]], ['  ', ['required' => true]],
        ];
    }

    public function testDecimalBoundsAndNestedBindingSurviveValidation(): void
    {
        $definition = ['fieldsets' => ['general' => ['fields' => [
            'post[price]' => ['validation' => ['number' => true, 'min' => 1.75, 'max' => 9.99]],
        ]]]];
        self::assertSame([], $this->validator()->validate(['post' => ['price' => '1.75']], $definition));
        self::assertArrayHasKey('post[price]', $this->validator()->validate(['post' => ['price' => '1.74']], $definition));
    }

    private function validator(?ObjectManagerInterface $objectManager = null): Validator
    {
        return new Validator($objectManager ?? $this->createStub(ObjectManagerInterface::class));
    }

    public function testFieldsetRequiredFieldReportsItsLabel(): void
    {
        $errors = $this->validator()->validate([], [
            'fieldsets' => [
                'general' => [
                    'fields' => [
                        'title' => ['label' => 'Page Title', 'validation' => ['required' => true]],
                    ],
                ],
            ],
        ]);

        $this->assertSame(['title' => 'Page Title is required'], $errors);
    }

    /**
     * The gap this whole change is about. A layout-tree form names its fields as strings and keeps
     * their config in `overrides.fields`, so a validator that only walks fieldsets sees nothing to
     * check and answers "no errors" to any payload at all.
     */
    public function testLayoutTreeRequiredFieldIsEnforced(): void
    {
        $errors = $this->validator()->validate(['sku' => 'ABC'], [
            'layout' => [
                ['type' => 'section', 'fields' => ['name', 'sku']],
            ],
            'overrides' => [
                'fields' => [
                    'name' => ['label' => 'Product Name', 'validation' => ['required' => true]],
                ],
            ],
        ]);

        $this->assertSame(['name' => 'Product Name is required'], $errors);
    }

    public function testLayoutTreeRuleOnANestedChildIsEnforced(): void
    {
        $errors = $this->validator()->validate(['contact_email' => 'not-an-address'], [
            'layout' => [
                [
                    'type' => 'row',
                    'children' => [
                        [
                            'type' => 'column',
                            'children' => [
                                ['type' => 'section', 'fields' => ['contact_email']],
                            ],
                        ],
                    ],
                ],
            ],
            'overrides' => [
                'fields' => [
                    'contact_email' => ['label' => 'Contact Email', 'validation' => ['email' => true]],
                ],
            ],
        ]);

        $this->assertSame(['contact_email' => 'Contact Email must be a valid email address'], $errors);
    }

    /**
     * A field the definition removes is not a field, so its rules must not fire. Without this the
     * fix would introduce a form that cannot be saved at all: the control is absent from the page,
     * so the payload can never carry it, so a required rule left behind would reject every submit.
     */
    public function testRemovedOverrideIsNotValidated(): void
    {
        $errors = $this->validator()->validate([], [
            'layout' => [
                ['type' => 'section', 'fields' => ['news_to_date']],
            ],
            'overrides' => [
                'fields' => [
                    'news_to_date' => ['$remove' => true, 'validation' => ['required' => true]],
                ],
            ],
        ]);

        $this->assertSame([], $errors);
    }

    /**
     * A fieldset entry is the whole config for a field; an `overrides` entry is a patch over one
     * the tree names. When a definition says both, the complete statement wins.
     */
    public function testFieldsetConfigWinsOverAnOverrideForTheSameField(): void
    {
        $errors = $this->validator()->validate(['title' => ''], [
            'layout' => [
                ['type' => 'section', 'fields' => ['title']],
            ],
            'overrides' => [
                'fields' => [
                    'title' => ['label' => 'Override Label', 'validation' => ['required' => true]],
                ],
            ],
            'fieldsets' => [
                'general' => [
                    'fields' => [
                        'title' => ['label' => 'Fieldset Label', 'validation' => ['required' => true]],
                    ],
                ],
            ],
        ]);

        $this->assertSame(['title' => 'Fieldset Label is required'], $errors);
    }

    /**
     * A field named by the tree with no override at all carries no rules, and must not become an
     * error just by being named. Most fields in a layout-tree form are exactly this.
     */
    public function testLayoutFieldWithNoOverrideProducesNoError(): void
    {
        $errors = $this->validator()->validate([], [
            'layout' => [
                ['type' => 'section', 'fields' => ['name', 'sku']],
            ],
        ]);

        $this->assertSame([], $errors);
    }

    /**
     * @param array<string, mixed> $rules
     */
    #[DataProvider('ruleProvider')]
    public function testEachRuleFiresFromALayoutTreeToo(array $rules, mixed $value, string $expected): void
    {
        $errors = $this->validator()->validate(['field' => $value], [
            'layout' => [
                ['type' => 'section', 'fields' => ['field']],
            ],
            'overrides' => [
                'fields' => [
                    'field' => ['label' => 'Field', 'validation' => $rules],
                ],
            ],
        ]);

        $this->assertSame(['field' => $expected], $errors);
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: mixed, 2: string}>
     */
    public static function ruleProvider(): array
    {
        return [
            'minLength' => [['minLength' => 5], 'abc', 'Field must be at least 5 characters'],
            'maxLength' => [['maxLength' => 2], 'abc', 'Field must not exceed 2 characters'],
            'pattern'   => [['pattern' => '/^\d+$/'], 'abc', 'Field has an invalid format'],
            'min'       => [['min' => 10], '4', 'Field must be at least 10'],
            'max'       => [['max' => 10], '40', 'Field must not exceed 10'],
            'email'     => [['email' => true], 'nope', 'Field must be a valid email address'],
        ];
    }

    /**
     * A `custom` validator has to be reachable from a layout-tree field as well, or an extension
     * that declares one gets it honoured on half the forms and silently skipped on the other half.
     */
    public function testCustomValidatorIsReachedFromALayoutTree(): void
    {
        $custom = $this->createMock(FieldValidatorInterface::class);
        $custom->expects($this->once())
            ->method('validate')
            ->with('coupon', 'BAD')
            ->willReturn('Coupon is not redeemable');

        $objectManager = $this->createMock(ObjectManagerInterface::class);
        $objectManager->expects($this->once())
            ->method('get')
            ->with('Vendor\Module\Model\CouponValidator')
            ->willReturn($custom);

        $errors = $this->validator($objectManager)->validate(['coupon' => 'BAD'], [
            'layout' => [
                ['type' => 'section', 'fields' => ['coupon']],
            ],
            'overrides' => [
                'fields' => [
                    'coupon' => ['validation' => ['custom' => 'Vendor\Module\Model\CouponValidator']],
                ],
            ],
        ]);

        $this->assertSame(['coupon' => 'Coupon is not redeemable'], $errors);
    }

    public function testEmptyDefinitionValidatesNothing(): void
    {
        $this->assertSame([], $this->validator()->validate(['anything' => 'at all'], []));
    }
}
