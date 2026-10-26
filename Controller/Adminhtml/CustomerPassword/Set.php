<?php

declare(strict_types=1);

namespace Nebula\Theme\Controller\Adminhtml\CustomerPassword;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\Auth\Session as AdminSession;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\AuthenticationException;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Psr\Log\LoggerInterface;
use Nebula\Theme\Model\Customer\PasswordSetter;
use Nebula\Theme\Model\Customer\SetPasswordRequest;

/**
 * One POST, one outcome.
 *
 * WHY A CONTROLLER RATHER THAN A PLUGIN ON THE CUSTOMER SAVE
 *
 * The extension this replaces does the work in an `around` plugin on
 * `Customer\Controller\Adminhtml\Index\Save`, and four of its defects are that
 * decision rather than four separate mistakes. The save half-succeeds, because
 * the password is written after the customer is saved and a failure there still
 * returns the success redirect. A validation failure redirects to the edit page
 * before the save runs, so every other field the administrator was editing is
 * silently discarded. Every submit saves the customer twice, firing every
 * observer twice. And the administrator's own password has to ride inside the
 * customer form, where a password manager will fill it on page load and post it
 * with every ordinary save.
 *
 * Setting a password is not a field on a form. It is its own act, with its own
 * permission, its own confirmation and its own answer.
 */
class Set extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Nebula_Theme::customer_set_password';

    /** Failed step-ups allowed in one admin session before it is ended. */
    private const MAX_STEP_UP_FAILURES = 3;

    private const SESSION_FAILURE_KEY = 'nebula_set_password_failures';

    /**
     * @param \Magento\Backend\App\Action\Context $context
     * @param \Magento\Backend\Model\Auth\Session $adminSession
     * @param \Nebula\Theme\Model\Customer\PasswordSetter $passwordSetter
     * @param \Magento\Framework\Controller\Result\JsonFactory $jsonFactory
     * @param \Psr\Log\LoggerInterface $logger
     */
    public function __construct(
        Context $context,
        private readonly AdminSession $adminSession,
        private readonly PasswordSetter $passwordSetter,
        private readonly JsonFactory $jsonFactory,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    /**
     * @return \Magento\Framework\Controller\Result\Json
     */
    public function execute(): Json
    {
        $result = $this->jsonFactory->create();
        $request = $this->getRequest();

        $customerId = (int) $request->getParam('customer_id');
        $password = (string) $request->getParam('password');
        $adminPassword = (string) $request->getParam('admin_password');

        if ($customerId <= 0 || $password === '') {
            return $this->refuse($result, __('Choose a customer and a password.'));
        }

        try {
            $this->verifyItIsStillThem($adminPassword);
        } catch (AuthenticationException $e) {
            return $this->refuse($result, $e->getMessage(), $this->recordStepUpFailure());
        }

        $adminUser = $this->adminSession->getUser();

        try {
            $notified = $this->passwordSetter->set(
                new SetPasswordRequest(
                    $customerId,
                    $password,
                    (bool) $request->getParam('notify'),
                    (bool) $request->getParam('unlock'),
                    (int) ($adminUser?->getId() ?? 0),
                    (string) ($adminUser?->getUserName() ?? ''),
                    (string) $request->getServer('REMOTE_ADDR', '')
                )
            );
        } catch (NoSuchEntityException $e) {
            return $this->refuse($result, __('That customer no longer exists.'));
        } catch (LocalizedException $e) {
            // The policy's own words. It names the rule that was broken, which is
            // the difference between one more attempt and three.
            return $this->refuse($result, $e->getMessage());
        } catch (\Exception $e) {
            $this->logger->error('Nebula: setting a customer password failed.', ['error' => $e->getMessage()]);

            return $this->refuse($result, __('The password could not be set. Please try again.'));
        }

        return $result->setData([
            'success' => true,
            'message' => $notified
                ? __('The password is set. The customer has been emailed and signed out everywhere.')
                : __('The password is set. The customer has been signed out everywhere.'),
        ]);
    }

    /**
     * The administrator proves they are still at the keyboard.
     *
     * `verifyIdentity()` rather than a hash comparison, because it also refuses
     * an account that has since been deactivated.
     *
     * @param string $adminPassword
     * @return void
     * @throws \Magento\Framework\Exception\AuthenticationException
     */
    private function verifyItIsStillThem(string $adminPassword): void
    {
        $user = $this->adminSession->getUser();

        if ($user === null) {
            throw new AuthenticationException(__('Your session has ended. Please sign in again.'));
        }

        if ($adminPassword === '' || !$user->verifyIdentity($adminPassword)) {
            throw new AuthenticationException(__('That is not your password. The customer password is unchanged.'));
        }

        $this->adminSession->setData(self::SESSION_FAILURE_KEY, 0);
    }

    /**
     * Three wrong answers end the session.
     *
     * Nothing else on the customer page asks for a password, so a script working
     * through guesses here is worth noticing rather than serving. The counter is
     * per session, which is where the guessing would be happening.
     *
     * @return bool Whether this failure ended the session.
     */
    private function recordStepUpFailure(): bool
    {
        $failures = (int) $this->adminSession->getData(self::SESSION_FAILURE_KEY) + 1;
        $this->adminSession->setData(self::SESSION_FAILURE_KEY, $failures);

        if ($failures < self::MAX_STEP_UP_FAILURES) {
            return false;
        }

        $this->logger->warning(
            'Nebula: admin session ended after repeated password confirmation failures.',
            ['admin_username' => (string) ($this->adminSession->getUser()?->getUserName() ?? '')]
        );
        $this->_auth->logout();

        return true;
    }

    /**
     * A refusal says what was wrong and nothing else.
     *
     * No password, no admin password, no generated value, in any branch. This is
     * where that normally leaks: the error path echoes the input back to help
     * with debugging and then ships.
     *
     * @param \Magento\Framework\Controller\Result\Json $result
     * @param \Magento\Framework\Phrase|string $message
     * @param bool $sessionEnded
     * @return \Magento\Framework\Controller\Result\Json
     */
    private function refuse(Json $result, $message, bool $sessionEnded = false): Json
    {
        return $result->setData([
            'success' => false,
            'message' => (string) $message,
            'session_ended' => $sessionEnded,
        ]);
    }
}
