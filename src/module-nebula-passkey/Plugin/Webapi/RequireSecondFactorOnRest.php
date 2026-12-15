<?php

declare(strict_types=1);

namespace Nebula\Passkey\Plugin\Webapi;

use Magento\Authorization\Model\UserContextInterface;
use Magento\Framework\Webapi\Exception as WebapiException;
use Magento\Framework\Webapi\Rest\Request;
use Magento\Webapi\Controller\Rest\RequestValidator;
use Nebula\Passkey\Model\Enrolment\TokenCustomerGate;

/**
 * Answers 403 to a REST call made with the customer token of someone the second factor gate holds back.
 *
 * Runs before the request is validated, so it covers anonymous routes called with a customer token
 * as well as customer routes. Signing in again stays reachable: the token endpoint is the way to
 * replace a token.
 */
class RequireSecondFactorOnRest
{
    /**
     * Paths that stay reachable.
     */
    private const ALLOWED_PATHS = [
        '/V1/integration/customer/token',
        '/V1/integration/customer/web-api-token',
    ];

    /**
     * @param \Nebula\Passkey\Model\Enrolment\TokenCustomerGate $gate
     * @param \Magento\Authorization\Model\UserContextInterface $userContext
     * @param \Magento\Framework\Webapi\Rest\Request $request
     */
    public function __construct(
        private readonly TokenCustomerGate $gate,
        private readonly UserContextInterface $userContext,
        private readonly Request $request
    ) {
    }

    /**
     * @param \Magento\Webapi\Controller\Rest\RequestValidator $subject
     * @return void
     * @throws \Magento\Framework\Webapi\Exception
     */
    public function beforeValidate(RequestValidator $subject): void
    {
        if (in_array(rtrim((string) $this->request->getPathInfo(), '/'), self::ALLOWED_PATHS, true)) {
            return;
        }

        $refusal = $this->gate->refusal($this->userContext->getUserType(), $this->userContext->getUserId());
        if ($refusal !== null) {
            throw new WebapiException($refusal, 0, WebapiException::HTTP_FORBIDDEN);
        }
    }
}
