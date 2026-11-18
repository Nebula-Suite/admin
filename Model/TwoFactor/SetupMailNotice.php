<?php

declare(strict_types=1);

namespace Nebula\Passkey\Model\TwoFactor;

use Magento\Backend\Model\Auth\Session as BackendAuthSession;

/**
 * What happened to the last setup mail this session asked for, so the setup screen can say so.
 *
 * Kept in the admin session rather than as a one-off flash message, so the notice survives a reload
 * and is replaced, not stacked, by a resend.
 */
class SetupMailNotice
{
    public const STATUS_SENT = 'sent';
    public const STATUS_FAILED = 'failed';
    public const STATUS_NOT_PERMITTED = 'not_permitted';

    public const RESEND_AFTER = 60;

    private const SESSION_KEY = 'nebula_passkey_setup_mail';

    /**
     * @param \Magento\Backend\Model\Auth\Session $authSession
     */
    public function __construct(
        private readonly BackendAuthSession $authSession
    ) {
    }

    /**
     * @param string $status One of the STATUS_ constants
     * @param string $email The address the mail went, or would have gone, to
     * @param int $at Unix timestamp
     * @return void
     */
    public function record(string $status, string $email, int $at): void
    {
        $this->authSession->setData(self::SESSION_KEY, [
            'status' => $status,
            'email' => $this->mask($email),
            'at' => $at,
        ]);
    }

    /**
     * @return array{status: string, email: string, at: int}|null
     */
    public function get(): ?array
    {
        $notice = $this->authSession->getData(self::SESSION_KEY);

        return is_array($notice) && isset($notice['status'], $notice['email'], $notice['at']) ? $notice : null;
    }

    /**
     * Whether another mail may go out now, which is never within a minute of the last one sent.
     *
     * @param int $now Unix timestamp
     * @return bool
     */
    public function canSend(int $now): bool
    {
        $notice = $this->get();

        return $notice === null
            || $notice['status'] !== self::STATUS_SENT
            || $now - (int) $notice['at'] >= self::RESEND_AFTER;
    }

    /**
     * `jane.doe@example.com` becomes `j•••@example.com`: enough to recognise, not enough to harvest.
     *
     * @param string $email
     * @return string
     */
    public function mask(string $email): string
    {
        $at = strrpos($email, '@');
        if ($at === false || $at === 0) {
            return '•••';
        }

        return mb_substr($email, 0, 1) . '•••' . substr($email, $at);
    }
}
