<?php

declare(strict_types=1);

namespace Nebula\User\Controller\Adminhtml\Tfa;

use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Exception\AuthorizationException;
use Magento\TwoFactorAuth\Api\Exception\NotificationExceptionInterface;
use Magento\TwoFactorAuth\Api\UserConfigRequestManagerInterface;
use Magento\User\Model\ResourceModel\User\CollectionFactory as UserCollectionFactory;
use Magento\User\Model\User;
use Psr\Log\LoggerInterface;

/**
 * Invite one or more administrators to set up two-step verification.
 *
 * WHAT THIS DOES NOT BUILD, AND WHY
 *
 * `Magento_TwoFactorAuth` already ships the whole enrolment mechanism: a signed
 * token scoped to one user id and valid for an hour
 * ({@see \Magento\TwoFactorAuth\Model\UserConfig\SignedTokenManager}), the
 * adminhtml templates `tfa_admin_user_config_required` and
 * `tfa_admin_app_config_required`, and a public landing action
 * (`Controller\Adminhtml\Tfa\Index`, whose `$_publicActions` exists verbatim
 * "to give the email link a place to set the token without causing a loop").
 * `UserConfigRequestManagerInterface::sendConfigRequestTo()` ties the three
 * together, and core calls it only for the signed-in user when they hit the 2FA
 * gate themselves (`Tfa\Requestconfig` reads `$session->getUser()`).
 *
 * So the gap was never the token, the route or the template. It was that no
 * administrator could send the invitation to ANOTHER administrator. That is all
 * this adds, and it deliberately reuses core's sender rather than minting a
 * second enrolment credential with its own lifetime and its own scope rules.
 *
 * WHAT THE LINK CAN DO
 *
 * Nothing on its own that the recipient could not already do. The token is
 * issued for one user id, so it cannot enrol a factor on another account, and
 * the landing action still puts the recipient through the normal sign-in and
 * provider flow. Inviting is therefore not equivalent to handing out a
 * credential for the account.
 */
class Invite extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Magento_User::acl_users';

    public function __construct(
        Action\Context $context,
        private readonly UserConfigRequestManagerInterface $configRequestManager,
        private readonly UserCollectionFactory $userCollectionFactory,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    public function execute(): Redirect
    {
        $redirect = $this->resultRedirectFactory->create()->setPath('adminhtml/user/index');

        $userIds = $this->getRequest()->getParam('ids', []);
        if (!is_array($userIds) || $userIds === []) {
            $this->messageManager->addErrorMessage(__('Please select administrators to invite.'));

            return $redirect;
        }

        $collection = $this->userCollectionFactory->create()
            ->addFieldToFilter('user_id', ['in' => array_map('intval', $userIds)]);

        $invited = 0;
        $alreadySet = 0;

        /** @var User $user */
        foreach ($collection as $user) {
            $userId = (int) $user->getId();

            // Somebody who has already enrolled needs no invitation, and sending
            // one anyway would tell them to redo something that is done.
            if (!$this->configRequestManager->isConfigurationRequiredFor($userId)) {
                $alreadySet++;
                continue;
            }

            try {
                $this->configRequestManager->sendConfigRequestTo($user);
                $invited++;
            } catch (AuthorizationException) {
                // The target's ROLE lacks Magento_TwoFactorAuth::config, so core
                // refuses to invite them to a screen they cannot open. Ten of the
                // shipped role templates were in exactly this state (#287), so
                // name the person rather than reporting a generic failure.
                $this->messageManager->addErrorMessage(
                    __(
                        '%1 cannot be invited: their role is not allowed to configure two-step verification.',
                        $user->getUserName()
                    )
                );
            } catch (NotificationExceptionInterface $e) {
                $this->logger->error(
                    'Nebula: 2FA enrolment invitation not sent.',
                    ['admin_user_id' => $userId, 'error' => $e->getMessage()]
                );
                $this->messageManager->addErrorMessage(
                    __('The invitation to %1 could not be sent. Please check the mail configuration.', $user->getUserName())
                );
            }
        }

        if ($invited > 0) {
            $this->messageManager->addSuccessMessage(
                __('Invited %1 administrator(s) to set up two-step verification.', $invited)
            );
        }

        if ($alreadySet > 0) {
            $this->messageManager->addNoticeMessage(
                __('%1 of the selected administrators had already set it up and were not invited.', $alreadySet)
            );
        }

        return $redirect;
    }

    /**
     * The same two rights as core's `Tfa\Reset`, its own action on somebody else's second factor.
     */
    protected function _isAllowed(): bool
    {
        return parent::_isAllowed() && $this->_authorization->isAllowed('Magento_TwoFactorAuth::tfa');
    }
}
