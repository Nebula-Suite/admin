<?php

declare(strict_types=1);

namespace Nebula\Passkey\Test\Unit\Model\TwoFactor;

use Magento\Backend\Model\Auth\Session as BackendAuthSession;
use PHPUnit\Framework\TestCase;
use Nebula\Passkey\Model\TwoFactor\SetupMailNotice;

/**
 * What the setup screen says about the last mail: where it went, when, and whether another may go.
 */
class SetupMailNoticeTest extends TestCase
{
    public function testTheAddressIsMaskedButRecognisable(): void
    {
        $notice = $this->notice();

        $this->assertSame('j•••@example.com', $notice->mask('jane.doe@example.com'));
        $this->assertSame('t•••@example.test', $notice->mask('tfa-proof-36@example.test'));
        $this->assertSame('•••', $notice->mask('no-at-sign'));
        $this->assertSame('•••', $notice->mask('@example.com'));
    }

    public function testARecordedSendIsReadBackMasked(): void
    {
        $notice = $this->notice();
        $notice->record(SetupMailNotice::STATUS_SENT, 'jane.doe@example.com', 1000);

        $this->assertSame(
            ['status' => SetupMailNotice::STATUS_SENT, 'email' => 'j•••@example.com', 'at' => 1000],
            $notice->get()
        );
    }

    public function testNothingRecordedReadsAsNoNotice(): void
    {
        $this->assertNull($this->notice()->get());
    }

    public function testAResendWaitsAMinuteAfterASend(): void
    {
        $notice = $this->notice();
        $notice->record(SetupMailNotice::STATUS_SENT, 'jane@example.com', 1000);

        $this->assertFalse($notice->canSend(1000 + SetupMailNotice::RESEND_AFTER - 1));
        $this->assertTrue($notice->canSend(1000 + SetupMailNotice::RESEND_AFTER));
    }

    public function testAFailedSendCanBeRetriedAtOnce(): void
    {
        $notice = $this->notice();
        $notice->record(SetupMailNotice::STATUS_FAILED, 'jane@example.com', 1000);

        $this->assertTrue($notice->canSend(1001));
    }

    /**
     * `setData()` resolves through `SessionManager::__call`, which a stub cannot override, so the
     * double is a subclass over an in-memory bag, as in `AdminTotpSessionTest`.
     *
     * @return \Nebula\Passkey\Model\TwoFactor\SetupMailNotice
     */
    private function notice(): SetupMailNotice
    {
        $session = new class extends BackendAuthSession {
            /** @var array<string, mixed> */
            private array $bag = [];

            public function __construct()
            {
            }

            public function getData($key = '', $clear = false)
            {
                return $this->bag[$key] ?? null;
            }

            public function setData($key, $value = null)
            {
                $this->bag[$key] = $value;
                return $this;
            }
        };

        return new SetupMailNotice($session);
    }
}
