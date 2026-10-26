<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\Customer;

use Magento\Customer\Model\AccountManagement;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\InputException;
use Magento\Framework\Stdlib\StringUtils;
use PHPUnit\Framework\TestCase;
use Nebula\Theme\Model\Customer\PasswordPolicy;

/**
 * One case per rule, because the point of this class is that there are four of
 * them and the extension it replaces enforces one.
 *
 * Each case also asserts the message names the rule it broke. A refusal that
 * says only "invalid password" sends the administrator back to guess, and this
 * dialog is meant to shorten a support call rather than extend it.
 */
class PasswordPolicyTest extends TestCase
{
    private function policy(int $minimum = 8, int $classes = 3): PasswordPolicy
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(
            static fn (string $path): int => match ($path) {
                AccountManagement::XML_PATH_MINIMUM_PASSWORD_LENGTH => $minimum,
                AccountManagement::XML_PATH_REQUIRED_CHARACTER_CLASSES_NUMBER => $classes,
                default => 0,
            }
        );

        return new PasswordPolicy($scopeConfig, new StringUtils());
    }

    public function testAcceptsAPasswordThatMeetsEveryRule(): void
    {
        $this->policy()->validate('Autumn2026!');

        $this->expectNotToPerformAssertions();
    }

    public function testRefusesAPasswordAboveTheCeiling(): void
    {
        $this->expectException(InputException::class);
        $this->expectExceptionMessageMatches('/at most 256 characters/');

        $this->policy()->validate(str_repeat('Aa1!', 65));
    }

    public function testRefusesAPasswordBelowTheConfiguredMinimum(): void
    {
        $this->expectException(InputException::class);
        $this->expectExceptionMessageMatches('/at least 12 characters/');

        $this->policy(12)->validate('Autumn2026!');
    }

    public function testRefusesALeadingOrTrailingSpace(): void
    {
        $this->expectException(InputException::class);
        $this->expectExceptionMessageMatches('/begin or end with a space/');

        $this->policy()->validate('Autumn2026! ');
    }

    public function testRefusesTooFewCharacterClasses(): void
    {
        $this->expectException(InputException::class);
        $this->expectExceptionMessageMatches('/Minimum of different classes of characters in password is 3/');

        $this->policy()->validate('autumnleaves');
    }

    /**
     * The count is of classes present, not of characters. Two of the four is a
     * pass when the store asks for two, and the same password fails at three.
     */
    public function testCountsClassesRatherThanCharacters(): void
    {
        $this->policy(8, 2)->validate('autumn2026');

        $this->expectException(InputException::class);
        $this->policy(8, 3)->validate('autumn2026');
    }

    /**
     * The hint under the field is built from the same two config values the
     * check reads, so the dialog cannot state a rule the store does not have.
     */
    public function testDescribesTheRuleItEnforces(): void
    {
        $described = $this->policy(10, 2)->describe();

        self::assertStringContainsString('10', $described);
        self::assertStringContainsString('2', $described);
    }
}
