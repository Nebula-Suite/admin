<?php

declare(strict_types=1);

namespace Nebula\Form\Test\Unit\Model\Field;

use Magento\Framework\AuthorizationInterface;
use PHPUnit\Framework\TestCase;
use Nebula\Form\Model\Field\FieldAclGuard;

/**
 * The render half of field-level ACL.
 *
 * Note what is NOT asserted here: that hiding a field prevents anything. It does
 * not, and treating this class as the gate is the mistake the feature is built
 * to avoid. The enforcement lives in
 * Nebula\Roles\Plugin\ProtectProductAttributes, driven by the same map so
 * the two cannot disagree about what is protected.
 */
class FieldAclGuardTest extends TestCase
{
    private const MAP = [
        'Nebula_Roles::product_price' => ['price', 'special_price', 'cost'],
        'Nebula_Roles::product_inventory' => ['qty'],
    ];

    /**
     * @param array<string, bool> $grants resource => allowed
     */
    private function guard(array $grants): FieldAclGuard
    {
        $authorization = $this->createMock(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturnCallback(
            static fn ($resource, $privilege = null): bool => $grants[(string) $resource] ?? false
        );

        return new FieldAclGuard($authorization, self::MAP);
    }

    public function testAnUnprotectedAttributeIsAlwaysEditable(): void
    {
        // Every attribute the map does not mention, which is nearly all of them.
        $guard = $this->guard([]);

        self::assertTrue($guard->isEditable('name'));
        self::assertTrue($guard->isEditable('description'));
        self::assertNull($guard->resourceFor('name'));
    }

    public function testAProtectedAttributeIsWithheldWithoutItsResource(): void
    {
        $guard = $this->guard([]);

        self::assertFalse($guard->isEditable('price'));
        self::assertSame('Nebula_Roles::product_price', $guard->resourceFor('price'));
    }

    public function testAProtectedAttributeIsEditableWithItsResource(): void
    {
        $guard = $this->guard(['Nebula_Roles::product_price' => true]);

        self::assertTrue($guard->isEditable('price'));
        self::assertTrue($guard->isEditable('cost'));
    }

    public function testGroupsAreIndependent(): void
    {
        // Holding price must not imply inventory: the whole point of separate
        // resources is that a role can have one without the other.
        $guard = $this->guard(['Nebula_Roles::product_price' => true]);

        self::assertTrue($guard->isEditable('price'));
        self::assertFalse($guard->isEditable('qty'));
    }

    public function testTheUneditableListIsWhatTheSaveGuardWillDiff(): void
    {
        $guard = $this->guard(['Nebula_Roles::product_inventory' => true]);

        $uneditable = $guard->getUneditableAttributes();

        sort($uneditable);
        self::assertSame(['cost', 'price', 'special_price'], $uneditable);
        self::assertNotContains('qty', $uneditable, 'A held resource contributes nothing to diff.');
    }

    public function testNothingIsUneditableForAnAdminHoldingEverything(): void
    {
        $guard = $this->guard([
            'Nebula_Roles::product_price' => true,
            'Nebula_Roles::product_inventory' => true,
        ]);

        self::assertSame([], $guard->getUneditableAttributes());
    }

    public function testAnEmptyMapProtectsNothing(): void
    {
        // The default. NebulaForm ships the mechanism, not the policy, so a form
        // engine with no module declaring protected fields behaves exactly as
        // before this feature existed.
        $authorization = $this->createMock(AuthorizationInterface::class);
        $authorization->expects(self::never())->method('isAllowed');

        $guard = new FieldAclGuard($authorization);

        self::assertTrue($guard->isEditable('price'));
        self::assertSame([], $guard->getUneditableAttributes());
    }
}
