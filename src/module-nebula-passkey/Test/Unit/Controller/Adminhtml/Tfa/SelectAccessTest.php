<?php

declare(strict_types=1);

namespace Nebula\Passkey\Test\Unit\Controller\Adminhtml\Tfa;

use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\Auth\Session as BackendAuthSession;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\ResultFactory;
use Magento\TwoFactorAuth\Api\TfaInterface;
use Magento\TwoFactorAuth\Api\TfaProviderSessionInterface;
use Magento\User\Model\User;
use Nebula\Passkey\Controller\Adminhtml\Tfa\Auth;
use Nebula\Passkey\Controller\Adminhtml\Tfa\Emaillink;
use Nebula\Passkey\Controller\Adminhtml\Tfa\Select;
use Nebula\Passkey\Model\TwoFactor\AdminSetupGate;
use Nebula\Passkey\Model\TwoFactor\Engine\Passkey;
use Nebula\Passkey\Model\TwoFactor\SetupMailNotice;
use Magento\TwoFactorAuth\Api\UserConfigRequestManagerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The provider chooser must open on a shop that does not offer passkeys.
 *
 * With `twofactorauth/general/force_providers` set to `google` only, the "Set up now" banner leads
 * to Select. Gating Select on the passkey provider made Magento render "You cannot go there" (403)
 * there. Select and Emaillink serve every provider, so only the passkey-only screens keep that gate.
 */
class SelectAccessTest extends TestCase
{
    private const USER_ID = 7;

    public function testSelectIsAllowedWhenPasskeyIsNotAnAllowedProvider(): void
    {
        $tfa = $this->tfaAllowing([]);
        $controller = $this->select($tfa, true);

        $this->assertTrue($this->isAllowed($controller));
    }

    public function testEmaillinkIsAllowedWhenPasskeyIsNotAnAllowedProvider(): void
    {
        $tfa = $this->tfaAllowing([]);
        $controller = new Emaillink(
            $this->context(true),
            $tfa,
            $this->session(true),
            $this->createMock(UserConfigRequestManagerInterface::class),
            $this->createMock(SetupMailNotice::class),
            $this->createMock(LoggerInterface::class)
        );

        $this->assertTrue($this->isAllowed($controller));
    }

    public function testSelectStillNeedsTheAclResource(): void
    {
        $this->assertFalse($this->isAllowed($this->select($this->tfaAllowing([]), false)));
    }

    public function testSelectStillNeedsASignedInUser(): void
    {
        $controller = new Select(
            $this->context(true),
            $this->tfaAllowing([]),
            $this->session(false),
            $this->createMock(TfaProviderSessionInterface::class),
            $this->createMock(AdminSetupGate::class)
        );

        $this->assertFalse($this->isAllowed($controller));
    }

    public function testPasskeyOnlyScreensKeepThePasskeyGate(): void
    {
        $auth = new Auth($this->context(true), $this->tfaAllowing([]), $this->session(true));
        $this->assertFalse($this->isAllowed($auth));

        $auth = new Auth($this->context(true), $this->tfaAllowing([Passkey::CODE]), $this->session(true));
        $this->assertTrue($this->isAllowed($auth));
    }

    private function select(TfaInterface $tfa, bool $acl): Select
    {
        return new Select(
            $this->context($acl),
            $tfa,
            $this->session(true),
            $this->createMock(TfaProviderSessionInterface::class),
            $this->createMock(AdminSetupGate::class)
        );
    }

    /**
     * @param string[] $allowedProviders
     */
    private function tfaAllowing(array $allowedProviders): TfaInterface
    {
        $tfa = $this->createMock(TfaInterface::class);
        $tfa->method('getProviderIsAllowed')->willReturnCallback(
            static fn (int $userId, string $code): bool => in_array($code, $allowedProviders, true)
        );
        $tfa->method('getProvidersToActivate')->willReturn([]);

        return $tfa;
    }

    private function context(bool $acl): Context
    {
        $authorization = $this->createMock(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturn($acl);
        $context = $this->createMock(Context::class);
        $context->method('getAuthorization')->willReturn($authorization);
        $context->method('getResultFactory')->willReturn($this->createMock(ResultFactory::class));

        return $context;
    }

    private function session(bool $signedIn): BackendAuthSession
    {
        $user = $this->createStub(User::class);
        $user->method('getId')->willReturn(self::USER_ID);

        return new class ($signedIn ? $user : null) extends BackendAuthSession {
            public function __construct(private readonly ?User $user)
            {
            }

            public function isLoggedIn()
            {
                return $this->user !== null;
            }

            public function getUser()
            {
                return $this->user;
            }
        };
    }

    private function isAllowed(object $controller): bool
    {
        return (new \ReflectionMethod($controller, '_isAllowed'))->invoke($controller);
    }
}
