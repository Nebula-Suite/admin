<?php

declare(strict_types=1);

namespace Nebula\Passkey\Test\Unit\Controller\Adminhtml\Auth;

use Magento\Backend\Model\Auth\Session as BackendAuthSession;
use Magento\Backend\Model\UrlInterface as BackendUrl;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\User\Model\User;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Nebula\Passkey\Api\V1\AdminAuthenticationVerifierInterface;
use Nebula\Passkey\Api\V1\Data\AdminAuthResultInterface;
use Nebula\Passkey\Controller\Adminhtml\Auth\Verify;
use Nebula\Passkey\Model\Authentication\AdminAccountGuard;
use Nebula\Passkey\Model\Authentication\AdminUserLoader;
use Nebula\Passkey\Model\Totp\PasskeySatisfiesTotp;
use Nebula\Passkey\Model\TwoFactor\AdminTwoFactorBridge;

/**
 * That a passkey sign-in tells BOTH second factors about itself.
 *
 * There are two of them and they are not the same thing. `AdminTwoFactorBridge` grants
 * `Magento_TwoFactorAuth`'s session, and it is a no-op when that module is not installed.
 * `PasskeySatisfiesTotp` marks THIS module's own admin second factor, which can be in force on an
 * install where Magento's module was never enabled at all, which is most of them.
 *
 * WHY THIS TEST EXISTS
 *
 * A mutation deleting the second call survived every other test in the estate. The wiring is one
 * line in a controller, nothing type-checks that it is there, and its absence is silent: an
 * administrator with a passkey AND two-step would simply be asked for a code after a sign-in that
 * should have waived it, which reads as the feature working rather than as a defect.
 *
 * WHY THE CALLS ARE RECORDED RATHER THAN EXPECTED
 *
 * `Verify::execute()` wraps everything in `catch (\Throwable)`. PHPUnit reports a violated
 * expectation BY THROWING, so `expects($this->once())` inside that try block is caught by the code
 * under test and the test passes on a mutant that never made the call. That trap has already cost
 * this estate two oracles, and it is recorded in the handoff.
 */
class VerifyTest extends TestCase
{
    private const ADMIN_ID = 7;

    /** @var array<int, array{0: int, 1: bool}> */
    private array $totpGrants = [];

    /** @var array<int, bool> */
    private array $bridgeGrants = [];

    /**
     * The control. A user-verified assertion reaches both, with the id of the user being seated.
     */
    public function testAUserVerifiedPasskeySignInTellsBothSecondFactors(): void
    {
        $this->verifyWith(userVerified: true);

        $this->assertSame([[self::ADMIN_ID, true]], $this->totpGrants, 'Nebula two-step was not told.');
        $this->assertSame([true], $this->bridgeGrants, 'Magento two-factor was not told.');
    }

    /**
     * And an assertion that only proved PRESENCE is passed on as such, rather than filtered out
     * here.
     *
     * The decision belongs in the two classes that own it, both of which refuse on a false. Making
     * it here as well would mean the rule lived in three places and could disagree with itself.
     */
    public function testAnAssertionThatOnlyProvedPresenceIsReportedHonestly(): void
    {
        $this->verifyWith(userVerified: false);

        $this->assertSame([[self::ADMIN_ID, false]], $this->totpGrants);
        $this->assertSame([false], $this->bridgeGrants);
    }

    private function verifyWith(bool $userVerified): void
    {
        $request = $this->createStub(RequestInterface::class);
        $request->method('getParam')->willReturnCallback(
            static fn (string $name) => $name === 'challengeToken' ? 'token' : 'assertion'
        );

        $authResult = $this->createStub(AdminAuthResultInterface::class);
        $authResult->method('getAdminUserId')->willReturn(self::ADMIN_ID);
        $authResult->method('wasUserVerified')->willReturn($userVerified);

        $verifier = $this->createStub(AdminAuthenticationVerifierInterface::class);
        $verifier->method('verify')->willReturn($authResult);

        $user = (new \ReflectionClass(User::class))->newInstanceWithoutConstructor();
        $user->setId(self::ADMIN_ID);

        $loader = $this->createStub(AdminUserLoader::class);
        $loader->method('loadById')->willReturn($user);

        $bridge = $this->createStub(AdminTwoFactorBridge::class);
        $bridge->method('grantIfPasskeyCountsAsTwoFactors')->willReturnCallback(
            function (bool $verified): bool {
                $this->bridgeGrants[] = $verified;

                return true;
            }
        );

        $satisfies = $this->createStub(PasskeySatisfiesTotp::class);
        $satisfies->method('grantIfPasskeyCountsAsTwoFactors')->willReturnCallback(
            function (int $adminUserId, bool $verified): bool {
                $this->totpGrants[] = [$adminUserId, $verified];

                return true;
            }
        );

        $json = $this->createStub(Json::class);
        $json->method('setData')->willReturnSelf();
        $json->method('setHttpResponseCode')->willReturnSelf();

        $jsonFactory = $this->createStub(JsonFactory::class);
        $jsonFactory->method('create')->willReturn($json);

        (new Verify(
            $request,
            $verifier,
            $loader,
            $this->createStub(AdminAccountGuard::class),
            $this->createStub(BackendAuthSession::class),
            $bridge,
            $satisfies,
            $jsonFactory,
            $this->createStub(BackendUrl::class),
            $this->createStub(LoggerInterface::class)
        ))->execute();
    }
}
