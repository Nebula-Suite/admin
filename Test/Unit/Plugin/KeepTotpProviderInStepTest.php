<?php

declare(strict_types=1);

namespace Nebula\Passkey\Test\Unit\Plugin;

use Nebula\Passkey\Model\Totp\AdminTwoStep;
use Nebula\Passkey\Model\TwoFactor\AdminTotpFactor;
use Nebula\Passkey\Plugin\KeepTotpProviderInStep;
use PHPUnit\Framework\TestCase;

class KeepTotpProviderInStepTest extends TestCase
{
    public function testAcceptedConfirmationActivates(): void
    {
        $factor = $this->createMock(AdminTotpFactor::class);
        $factor->expects($this->once())->method('confirmed')->with(5);

        $codes = ['a', 'b'];
        self::assertSame(
            $codes,
            (new KeepTotpProviderInStep($factor))
                ->afterConfirmEnrolment($this->createMock(AdminTwoStep::class), $codes, 5, '123456')
        );
    }

    public function testRefusedConfirmationChangesNothing(): void
    {
        $factor = $this->createMock(AdminTotpFactor::class);
        $factor->expects($this->never())->method('confirmed');

        self::assertNull(
            (new KeepTotpProviderInStep($factor))
                ->afterConfirmEnrolment($this->createMock(AdminTwoStep::class), null, 5, '000000')
        );
    }

    public function testDisableResets(): void
    {
        $factor = $this->createMock(AdminTotpFactor::class);
        $factor->expects($this->once())->method('disabled')->with(5);

        (new KeepTotpProviderInStep($factor))->afterDisable($this->createMock(AdminTwoStep::class), null, 5);
    }
}
