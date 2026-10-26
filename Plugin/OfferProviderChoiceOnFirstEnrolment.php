<?php

declare(strict_types=1);

namespace Nebula\Passkey\Plugin;

use Closure;
use Magento\Backend\Model\Auth\Session as BackendAuthSession;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\TwoFactorAuth\Api\TfaInterface;
use Magento\TwoFactorAuth\Controller\Adminhtml\Tfa\Requestconfig;
use Nebula\Passkey\Controller\Adminhtml\Tfa\Emaillink;

/**
 * Offers the choice of second factor before falling back to emailing a link.
 *
 * WHAT THIS CHANGES
 *
 * An administrator with no second factor yet is sent by Magento's observer to `tfa/tfa/requestconfig`,
 * which mails them a configuration link and shows a page saying so. On a shop with working mail that
 * is a detour; on an install whose mail goes nowhere it is a dead end, and it is the whole of the
 * first-run experience.
 *
 * This sends them to the selection screen first. Nothing is bypassed by doing so: the screen's only
 * inline option is the passkey, whose enrolment proves possession of the authenticator live, and
 * every other provider is a link back to this controller with the choice recorded, at which point
 * the email is sent exactly as before.
 *
 * WHY A PLUGIN AND NOT AN OBSERVER
 *
 * The redirect to `requestconfig` is issued by Magento's own predispatch observer, and a second
 * observer racing it would depend on declaration order. Intercepting the destination is
 * order-independent and leaves one description of when first enrolment is due, in the code that
 * already decides it.
 */
class OfferProviderChoiceOnFirstEnrolment
{
    public function __construct(
        private readonly TfaInterface $tfa,
        private readonly BackendAuthSession $authSession,
        private readonly RedirectFactory $redirectFactory
    ) {
    }

    /**
     * @return mixed
     */
    public function aroundExecute(Requestconfig $subject, Closure $proceed)
    {
        if (!$this->shouldOfferChoice()) {
            return $proceed();
        }

        return $this->redirect();
    }

    private function redirect(): Redirect
    {
        return $this->redirectFactory->create()->setPath('nebulapasskey/tfa/select');
    }

    private function shouldOfferChoice(): bool
    {
        if ($this->authSession->getData(Emaillink::CHOSE_EMAIL)) {
            return false;
        }

        if (!$this->authSession->isLoggedIn()) {
            return false;
        }

        $user = $this->authSession->getUser();
        if ($user === null || $user->getId() === null) {
            return false;
        }

        // Nothing to choose between is not a choice. One provider, or none, goes the way it always
        // did rather than through a screen with a single button on it.
        return count($this->tfa->getProvidersToActivate((int) $user->getId())) > 1;
    }
}
