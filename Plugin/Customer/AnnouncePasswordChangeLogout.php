<?php

declare(strict_types=1);

namespace Nebula\Theme\Plugin\Customer;

use Magento\Customer\Controller\Account\EditPost;
use Magento\Framework\Message\Factory as MessageFactory;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Message\MessageInterface;
use Nebula\Theme\Model\Customer\PasswordChangedInRequest;

/**
 * Tells a customer on the login page that they were signed out because their
 * password changed, and which password to use now.
 *
 * Core's EditPost logs out after a password change and redirects to the login
 * form with "You saved the account information." alone, which reads as a lost
 * session. Whether the password changed is taken from PasswordChangedInRequest,
 * filled by ClearMustChangePasswordOnSelfService after a successful
 * changePassword, so a failed change (wrong current password) adds nothing.
 */
class AnnouncePasswordChangeLogout
{
    /**
     * @param \Nebula\Theme\Model\Customer\PasswordChangedInRequest $passwordChanged
     * @param \Magento\Framework\Message\ManagerInterface $messageManager
     * @param \Magento\Framework\Message\Factory $messageFactory
     */
    public function __construct(
        private readonly PasswordChangedInRequest $passwordChanged,
        private readonly ManagerInterface $messageManager,
        private readonly MessageFactory $messageFactory
    ) {
    }

    /**
     * @param \Magento\Customer\Controller\Account\EditPost $subject
     * @param mixed $result
     * @return mixed
     */
    public function afterExecute(EditPost $subject, $result)
    {
        if ($this->passwordChanged->any()) {
            $this->messageManager->addUniqueMessages([
                $this->messageFactory->create(
                    MessageInterface::TYPE_SUCCESS,
                    (string) __('Your password has been changed. Log in with your new password.')
                ),
            ]);
        }

        return $result;
    }
}
