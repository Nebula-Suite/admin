<?php

declare(strict_types=1);

namespace Nebula\Passkey\Test\Unit\Model\TwoFactor;

use Magento\Framework\Module\Manager as ModuleManager;
use PHPUnit\Framework\TestCase;
use Nebula\Passkey\Model\Totp\TotpSecretStorage;
use Nebula\Passkey\Model\TwoFactor\AdminTwoStepEnforcement;

/**
 * The rule that decides whether a whole enforcement path runs.
 *
 * Both ways of getting it wrong are bad and they are bad differently, which is why this is tested
 * on its own rather than through the observer. Enforcing while `Magento_TwoFactorAuth` also
 * enforces gives an administrator two challenges from two modules that know nothing about each
 * other, and the likeliest result is a redirect loop between them. Enforcing against somebody with
 * no confirmed secret locks them out of an admin nobody can let them back into.
 */
class AdminTwoStepEnforcementTest extends TestCase
{
    private const ADMIN = 7;

    /**
     * The control. With Magento's module absent and a confirmed secret, the factor IS required, or
     * every refusal below would be satisfied by a class that never enforced anything.
     */
    public function testItEnforcesWhenNothingElseDoesAndTheFactorIsConfirmed(): void
    {
        $this->assertTrue(
            $this->enforcement(tfaEnabled: false, confirmed: true)->isRequiredFor(self::ADMIN)
        );
    }

    /**
     * Deference, and the assertion this class exists for.
     *
     * `Magento_TwoFactorAuth` enforces itself with its own predispatch observer. When it is on, it
     * owns the second factor and this module's job is the bridge that lets a user-verified passkey
     * satisfy it. Two enforcers on one sign-in route is the combination nobody tests.
     *
     * Note the secret IS confirmed here. That is deliberate: it is the case where this module has
     * every reason to think it should act, and must not.
     */
    public function testItDefersEntirelyWhenMagentoTwoFactorAuthIsEnabled(): void
    {
        $this->assertFalse(
            $this->enforcement(tfaEnabled: true, confirmed: true)->isRequiredFor(self::ADMIN)
        );
    }

    /**
     * An administrator with no confirmed secret is never held.
     *
     * `isConfirmed()` is false both for somebody who never enrolled and for somebody mid-enrolment,
     * which is the case that matters: an abandoned enrolment treated as active would gate somebody
     * behind a code they cannot produce, on an account only the shell can rescue.
     */
    public function testItNeverHoldsAnAdministratorWithNoConfirmedSecret(): void
    {
        $this->assertFalse(
            $this->enforcement(tfaEnabled: false, confirmed: false)->isRequiredFor(self::ADMIN)
        );
    }

    /**
     * The module question is answerable on its own, because the two-step PAGE needs it too:
     * offering to turn on a factor that a different module will ask for, in a different way, on a
     * different screen, is an offer worth not making.
     */
    public function testWhoTheEnforcerIsCanBeAskedWithoutAnAdministrator(): void
    {
        $this->assertTrue($this->enforcement(tfaEnabled: false, confirmed: false)->isTheEnforcer());
        $this->assertFalse($this->enforcement(tfaEnabled: true, confirmed: false)->isTheEnforcer());
    }

    /**
     * The storage is not even consulted when Magento's module owns the factor.
     *
     * A behavioural assertion rather than a tidiness one: it pins the ORDER, so deference cannot
     * become "ask the database first and then decide to ignore the answer". That ordering is what
     * keeps the common install, where this module does not enforce, free of a query on every single
     * admin request.
     */
    public function testItDoesNotEvenLookAtTheSecretWhenItIsNotTheEnforcer(): void
    {
        $storage = $this->createMock(TotpSecretStorage::class);
        $storage->expects($this->never())->method('isConfirmed');

        $moduleManager = $this->createStub(ModuleManager::class);
        $moduleManager->method('isEnabled')->willReturn(true);

        (new AdminTwoStepEnforcement($moduleManager, $storage))->isRequiredFor(self::ADMIN);
    }

    private function enforcement(bool $tfaEnabled, bool $confirmed): AdminTwoStepEnforcement
    {
        $moduleManager = $this->createStub(ModuleManager::class);
        $moduleManager->method('isEnabled')->willReturn($tfaEnabled);

        $storage = $this->createStub(TotpSecretStorage::class);
        $storage->method('isConfirmed')->willReturn($confirmed);

        return new AdminTwoStepEnforcement($moduleManager, $storage);
    }
}
