<?php

declare(strict_types=1);

namespace Nebula\Roles\Test\Unit\Plugin;

use Magento\AdvancedPricingImportExport\Model\Import\AdvancedPricing;
use Magento\Framework\AuthorizationInterface;
use Nebula\Form\Model\Field\FieldAclGuard;
use Nebula\Roles\Model\ActingUser;
use Nebula\Roles\Plugin\ProtectAdvancedPricingImport;
use PHPUnit\Framework\TestCase;

final class ProtectAdvancedPricingImportTest extends TestCase
{
    public function testARoleWithoutThePriceRightGetsAnErrorOnEveryRow(): void
    {
        $this->assertFalse($this->validate(false, 1, 1));
    }

    public function testOtherImportsAreLeftAlone(): void
    {
        $this->assertTrue($this->validate(true, 1, 0));
        $this->assertTrue($this->validate(false, null, 0));
        $this->assertFalse($this->validate(false, 1, 0, false));
    }

    private function validate(bool $isAllowed, ?int $userId, int $errors, bool $result = true): bool
    {
        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturn($isAllowed);
        $actingUser = $this->createStub(ActingUser::class);
        $actingUser->method('getUserId')->willReturn($userId);
        $import = $this->createMock(AdvancedPricing::class);
        $import->expects($this->exactly($errors))->method('addRowError');
        $guard = new FieldAclGuard($authorization, ['Nebula_Roles::product_price' => ['price']]);

        return (new ProtectAdvancedPricingImport($guard, $actingUser))->afterValidateRow($import, $result, ['sku' => 'A'], 0);
    }
}
