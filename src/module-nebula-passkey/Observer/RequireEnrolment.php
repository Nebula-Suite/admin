<?php

declare(strict_types=1);

namespace Nebula\Passkey\Observer;

use Magento\Framework\App\Action\Action;
use Magento\Framework\App\ActionFlag;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\Response\Http as HttpResponse;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\UrlInterface;
use Nebula\Passkey\Model\Enrolment\CurrentCustomerStatus;
use Nebula\Passkey\Model\Enrolment\EnrolmentSession;

/**
 * Sends a signed-in customer without a second factor to the enrolment page, when the website
 * enforces enrolment.
 *
 * A predispatch observer for the reason RequireTotpVerification is one: every way of becoming
 * signed in passes through it. During the grace period it sends the customer once per session and
 * lets them postpone; after it, every route outside the allowlist redirects until they enrol.
 *
 * Full page cache hits are served before predispatch, as they are for the TOTP gate. That leaves
 * cached catalogue pages reachable, which is harmless: they hold nothing of the customer's.
 */
class RequireEnrolment implements ObserverInterface
{
    /**
     * Every Nebula_Passkey storefront action: the enrolment page, passkey and TOTP set-up with
     * their AJAX endpoints, and the TOTP challenge.
     */
    private const ALLOWED_PREFIX = 'nebulapasskey_';

    /**
     * The ways out, and the private-content endpoint the enrolment page itself needs.
     */
    private const ALLOWED_ACTIONS = [
        'customer_account_logout',
        'customer_account_logoutsuccess',
        'customer_account_login',
        'customer_account_loginpost',
        'customer_section_load',
    ];

    public const ENROLMENT_PATH = 'nebulapasskey/account_enrolment';

    /**
     * @param \Nebula\Passkey\Model\Enrolment\CurrentCustomerStatus $status
     * @param \Nebula\Passkey\Model\Enrolment\EnrolmentSession $enrolmentSession
     * @param \Magento\Framework\App\ActionFlag $actionFlag
     * @param \Magento\Framework\UrlInterface $url
     */
    public function __construct(
        private readonly CurrentCustomerStatus $status,
        private readonly EnrolmentSession $enrolmentSession,
        private readonly ActionFlag $actionFlag,
        private readonly UrlInterface $url
    ) {
    }

    /**
     * @param \Magento\Framework\Event\Observer $observer
     * @return void
     */
    public function execute(Observer $observer): void
    {
        $request = $observer->getEvent()->getData('request');
        if (!$request instanceof HttpRequest) {
            return;
        }

        $fullActionName = strtolower((string) $request->getFullActionName());
        if (
            str_starts_with($fullActionName, self::ALLOWED_PREFIX)
            || in_array($fullActionName, self::ALLOWED_ACTIONS, true)
        ) {
            return;
        }

        $status = $this->status->get();
        if (!$status->isRequired()) {
            return;
        }

        // In grace the redirect is a prompt, not a wall: once per session, and never on a POST or
        // an AJAX call, where a redirect would lose what the customer just submitted.
        if (
            $status->isInGrace()
            && ($this->enrolmentSession->isDeferred() || !$request->isGet() || $request->isAjax())
        ) {
            return;
        }

        $this->actionFlag->set('', Action::FLAG_NO_DISPATCH, '1');

        $response = $observer->getEvent()->getData('controller_action')?->getResponse();
        if ($response instanceof HttpResponse) {
            $response->setRedirect($this->url->getUrl(self::ENROLMENT_PATH));
        }
    }
}
