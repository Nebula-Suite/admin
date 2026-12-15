<?php

declare(strict_types=1);

namespace Nebula\Passkey\Test\Unit\Model\TwoFactor\Engine;

use Magento\Framework\DataObject;
use Magento\User\Api\Data\UserInterface;
use Nebula\Passkey\Model\Totp\TotpVerificationResult;
use Nebula\Passkey\Model\Totp\TotpVerificationService;
use Nebula\Passkey\Model\TwoFactor\Engine\Totp;
use PHPUnit\Framework\TestCase;

/**
 * The engine only translates Magento's request into the shared verification service.
 */
class TotpTest extends TestCase
{
    private const ADMIN = 5;

    /**
     * @param TotpVerificationResult|null $result Null asserts the service is never asked.
     * @param string|null $code
     * @return bool
     */
    private function verify(?TotpVerificationResult $result, ?string $code): bool
    {
        $service = $this->createMock(TotpVerificationService::class);
        if ($result === null) {
            $service->expects($this->never())->method('verify');
        } else {
            $service->expects($this->once())->method('verify')->with(self::ADMIN, '123456')->willReturn($result);
        }
        $user = $this->createMock(UserInterface::class);
        $user->method('getId')->willReturn((string) self::ADMIN);

        return (new Totp($service))->verify($user, new DataObject(['tfa_code' => $code]));
    }

    public function testAcceptedCodePasses(): void
    {
        self::assertTrue($this->verify(TotpVerificationResult::accepted(), ' 123456 '));
    }

    public function testRecoveryCodePasses(): void
    {
        self::assertTrue($this->verify(TotpVerificationResult::acceptedWithRecoveryCode(9), '123456'));
    }

    public function testRefusedCodeFails(): void
    {
        self::assertFalse($this->verify(TotpVerificationResult::refused(__('No.')), '123456'));
    }

    public function testEmptyCodeNeverReachesTheService(): void
    {
        self::assertFalse($this->verify(null, null));
    }

    public function testAlwaysEnabled(): void
    {
        self::assertTrue((new Totp($this->createMock(TotpVerificationService::class)))->isEnabled());
    }
}
