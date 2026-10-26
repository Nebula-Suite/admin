<?php

declare(strict_types=1);

namespace Nebula\Passkey\Controller\Adminhtml\Tfa;

use Magento\Framework\App\Action\HttpGetActionInterface;

/**
 * "Email me a link instead", chosen from the selection screen.
 *
 * It records the choice and hands straight back to Magento, which owns the token, the message and
 * the screen that says it was sent. Re-implementing any of that here would be a second copy of a
 * security email to keep in step with the first.
 */
class Emaillink extends AbstractPasskeyTfaAction implements HttpGetActionInterface
{
    /**
     * Read by {@see \Nebula\Passkey\Plugin\OfferProviderChoiceOnFirstEnrolment}, which
     * otherwise sends this request back to the selection screen it came from.
     */
    public const CHOSE_EMAIL = 'nebula_passkey_chose_email_link';

    public function execute()
    {
        $this->authSession->setData(self::CHOSE_EMAIL, true);

        return $this->_redirect('tfa/tfa/requestconfig');
    }
}
