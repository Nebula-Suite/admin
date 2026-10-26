<?php

declare(strict_types=1);

namespace Nebula\Component\Model\Diagnostics;

use Magento\Backend\Model\Auth\Session;
use Magento\Framework\App\State;

/**
 * Whether the signed-in administrator sees the inert-call notice pill.
 *
 * The shims in `root.phtml` swallow a legacy call, warn on the console and
 * record it; `components/inert-notice.ts` summarises the ledger as a pill. The
 * console line is the soft-failure witness and is never optional. The pill is
 * the part a merchant should not have to look at, so it is a per-user choice
 * (#325).
 *
 * Stored in `admin_user.extra`, the same per-admin store `Nebula\Menu\Model\
 * PinnedItems` and the config-section pinning already use. Nothing here is a
 * new mechanism.
 *
 * Three states, not two. An administrator who has never answered gets developer
 * mode, which is what the pill did before this existed, so no production install
 * starts showing plumbing and no developer loses the diagnostic. An explicit
 * answer wins in both directions: off silences the pill on a developer install,
 * on shows it to an agency debugging a live one. Only the pill is affected
 * either way — see {@see self::isPillVisible()}.
 */
class InertNoticePreference
{
    public const EXTRA_KEY = 'nebulaInertNotice';

    public function __construct(
        private readonly Session $authSession,
        private readonly State $appState
    ) {
    }

    /**
     * This administrator's explicit choice, or null when they have never made one.
     *
     * @return bool|null
     */
    public function stored(): ?bool
    {
        $user = $this->authSession->getUser();
        if ($user === null) {
            return null;
        }

        $extra = $user->getExtra() ?: [];
        if (!array_key_exists(self::EXTRA_KEY, $extra) || $extra[self::EXTRA_KEY] === null) {
            return null;
        }

        return (bool) $extra[self::EXTRA_KEY];
    }

    /**
     * Whether to render the pill for this administrator.
     *
     * The console channel does NOT consult this and must not: a diagnostic an
     * operator can switch off is not a witness. This decides the pill alone.
     *
     * @return bool
     */
    public function isPillVisible(): bool
    {
        return $this->stored() ?? $this->isDeveloperMode();
    }

    /**
     * Record a choice for the signed-in administrator, or clear it with null so
     * they follow developer mode again.
     *
     * @param bool|null $visible
     * @return void
     */
    public function save(?bool $visible): void
    {
        $user = $this->authSession->getUser();
        if ($user === null) {
            // No session, no preference. Saving one can never be the reason a
            // request fails, the same posture as the merchandiser preferences.
            return;
        }

        $extra = $user->getExtra() ?: [];
        $extra[self::EXTRA_KEY] = $visible;
        $user->saveExtra($extra);
    }

    private function isDeveloperMode(): bool
    {
        return $this->appState->getMode() === State::MODE_DEVELOPER;
    }
}
