<?php

declare(strict_types=1);

namespace Nebula\Passkey\Test\Unit\Model\TwoFactor;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Module\Manager as ModuleManager;
use Magento\Framework\ObjectManagerInterface;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\TestCase;
use Nebula\Passkey\Model\TwoFactor\AdminTwoFactorBridge;

/**
 * When a passkey sign-in is allowed to satisfy the install's two-factor requirement.
 *
 * This was verified end to end on 2026-08-06 against a real install with `Magento_TwoFactorAuth`
 * enabled and enforcing: with the setting on, a passkey sign-in landed on the dashboard; with it
 * off, the same flow with a freshly enrolled credential landed on `tfa/tfa/requestconfig`. Two
 * enrolments were needed for that comparison rather than one, because replaying an exported virtual
 * credential trips the signature-counter clone detection, which is the counter doing its job.
 *
 * That comparison is not repeatable in the suite. Enabling `Magento_TwoFactorAuth` makes every
 * admin password login land on the 2FA setup screen, which breaks the twenty-odd admin specs that
 * sign in with a password, and turning it on is the owner's decision rather than a test's. So the
 * repeatable artefact is here, and it asserts the decision itself.
 *
 * The oracle is whether `grantAccess()` was called. A test that navigated somewhere would observe
 * the symptom and would pass on an install where nothing was enforcing anything.
 */
class AdminTwoFactorBridgeTest extends TestCase
{
    /**
     * The control. Everything true, and the session is granted; without it, a bridge that granted
     * nothing at all would satisfy every refusal test below.
     */
    public function testGrantsWhenTheAssertionWasUserVerifiedAndTheMerchantAllowsIt(): void
    {
        $session = $this->tfaSession();

        $granted = $this->bridge($session, moduleEnabled: true, settingOn: true)
            ->grantIfPasskeyCountsAsTwoFactors(true);

        $this->assertTrue($granted);
        $this->assertTrue($session->granted, 'The two-factor session was never actually granted.');
    }

    /**
     * The security-critical case. An assertion that only proved somebody was present is possession
     * alone: one factor. Waiving a second factor for it would turn two-factor auth into one.
     */
    public function testGrantsNothingWhenTheAuthenticatorOnlyProvedPresence(): void
    {
        $session = $this->tfaSession();

        $granted = $this->bridge($session, moduleEnabled: true, settingOn: true)
            ->grantIfPasskeyCountsAsTwoFactors(false);

        $this->assertFalse($granted);
        $this->assertFalse($session->granted, 'The two-factor session was granted anyway.');
    }

    /**
     * With the module off there is nothing to satisfy, and saying so honestly matters: reporting
     * true would tell the caller a second factor had been waived when none was ever required.
     */
    public function testGrantsNothingWhenTwoFactorAuthIsNotInstalledOrEnabled(): void
    {
        $session = $this->tfaSession();

        $granted = $this->bridge($session, moduleEnabled: false, settingOn: true)
            ->grantIfPasskeyCountsAsTwoFactors(true);

        $this->assertFalse($granted);
        $this->assertFalse($session->granted, 'The two-factor session was granted anyway.');
    }

    /**
     * The merchant's override. Some installs are under a regime that names its second factors, and
     * that is not this module's call to make on their behalf.
     */
    public function testGrantsNothingWhenTheMerchantHasTurnedItOff(): void
    {
        $session = $this->tfaSession();

        $granted = $this->bridge($session, moduleEnabled: true, settingOn: false)
            ->grantIfPasskeyCountsAsTwoFactors(true);

        $this->assertFalse($granted);
        $this->assertFalse($session->granted, 'The two-factor session was granted anyway.');
    }

    /**
     * The user-verification check has to come first. Looking the two-factor session up at all on an
     * install where the module is absent is what would fatal, so the cheap refusals are ordered
     * ahead of the lookup rather than after it.
     */
    public function testNeverLooksUpTheTwoFactorSessionWhenItHasAlreadyRefused(): void
    {
        $objectManager = $this->createMock(ObjectManagerInterface::class);
        $objectManager->expects($this->never())->method('get');

        $bridge = new AdminTwoFactorBridge(
            $this->moduleManager(false),
            $this->scopeConfig(true),
            $objectManager,
            $this->createStub(LoggerInterface::class)
        );

        $this->assertFalse($bridge->grantIfPasskeyCountsAsTwoFactors(true));
    }

    /**
     * A bridge that cannot reach the two-factor session must leave the administrator at the 2FA
     * screen, which is the safe direction, rather than turning a valid passkey sign-in into an
     * error page. This is the case where `Magento_TwoFactorAuth` is enabled but something about its
     * wiring is broken.
     */
    public function testAFailedGrantIsLoggedAndNotThrown(): void
    {
        $objectManager = $this->createStub(ObjectManagerInterface::class);
        $objectManager->method('get')->willThrowException(new \RuntimeException('no such preference'));

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning');

        $bridge = new AdminTwoFactorBridge(
            $this->moduleManager(true),
            $this->scopeConfig(true),
            $objectManager,
            $logger
        );

        $this->assertFalse($bridge->grantIfPasskeyCountsAsTwoFactors(true));
    }

    public function testRegistrationGrantsNothingAndNeverLooksUpTheSessionWhenTwoFactorAuthIsDisabled(): void
    {
        $objectManager = $this->createMock(ObjectManagerInterface::class);
        $objectManager->expects($this->never())->method('get');

        (new AdminTwoFactorBridge(
            $this->moduleManager(false),
            $this->scopeConfig(true),
            $objectManager,
            $this->createStub(LoggerInterface::class)
        ))->grantAfterRegistration();
    }

    public function testRegistrationGrantsTheSessionWhenTwoFactorAuthIsEnabled(): void
    {
        $session = $this->tfaSession();

        $this->bridge($session, moduleEnabled: true, settingOn: false)->grantAfterRegistration();

        $this->assertTrue($session->granted);
    }

    private function bridge(
        object $tfaSession,
        bool $moduleEnabled,
        bool $settingOn
    ): AdminTwoFactorBridge {
        $objectManager = $this->createStub(ObjectManagerInterface::class);
        $objectManager->method('get')->willReturn($tfaSession);

        return new AdminTwoFactorBridge(
            $this->moduleManager($moduleEnabled),
            $this->scopeConfig($settingOn),
            $objectManager,
            $this->createStub(LoggerInterface::class)
        );
    }

    /**
     * A stand-in for TfaSessionInterface rather than a mock of it. The interface belongs to an
     * optional module, and a test that could only run where that module is installed would be a
     * test nobody runs.
     *
     * It RECORDS rather than asserts. The first version called `TestCase::fail()` from inside
     * `grantAccess()`, and a mutation run found that could not fail: `AssertionFailedError` is a
     * Throwable, so the bridge's own catch-all swallowed the test's failure and returned false,
     * which is exactly what the assertion then expected. The catch-all is correct in production, so
     * the oracle moved out of the double and into the test body.
     */
    private function tfaSession(): object
    {
        return new class {
            public bool $granted = false;

            public function grantAccess(): void
            {
                $this->granted = true;
            }
        };
    }

    private function moduleManager(bool $enabled): ModuleManager
    {
        $manager = $this->createStub(ModuleManager::class);
        $manager->method('isEnabled')->willReturn($enabled);

        return $manager;
    }

    private function scopeConfig(bool $flag): ScopeConfigInterface
    {
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('isSetFlag')->willReturn($flag);

        return $config;
    }
}
