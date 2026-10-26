<?php

declare(strict_types=1);

namespace Nebula\EmailTemplateEditor\Model\Vars\Builder;

use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Helper\View as CustomerViewHelper;
use Magento\Framework\DataObject;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;
use Nebula\EmailTemplateEditor\Model\Vars\VarBuilderInterface;
use Throwable;

/**
 * Mirrors the transport array built by
 * {@see \Magento\Customer\Model\EmailNotification::passwordResetConfirmation()}
 * for the "forgot password" email. The `rp_token` is a NON-FUNCTIONAL placeholder,
 * NEVER the customer's real reset token: a preview must not disclose a live
 * credential — the real token would let anyone with preview access hijack the reset.
 */
class PasswordResetVarBuilder implements VarBuilderInterface
{
    /** A deliberately fake reset token — the preview link is intentionally non-functional. */
    private const PREVIEW_RP_TOKEN = 'preview-token-not-a-real-reset-token';

    public function __construct(
        private readonly CustomerRepositoryInterface $customerRepository,
        private readonly CustomerViewHelper $customerViewHelper,
        private readonly StoreManagerInterface $storeManager,
        private readonly LoggerInterface $logger
    ) {
    }

    public function build(string $recordId, int $storeId): array
    {
        try {
            $customerId = (int) $recordId;
            $customer = $this->customerRepository->getById($customerId);
        } catch (Throwable $e) {
            $this->logger->notice('Nebula email editor: customer not found for preview.', [
                'recordId' => $recordId,
                'exception' => $e->getMessage(),
            ]);

            return [];
        }

        $customerData = new DataObject([
            'id' => $customer->getId(),
            'email' => $customer->getEmail(),
            'firstname' => $customer->getFirstname(),
            'lastname' => $customer->getLastname(),
            'name' => $this->customerViewHelper->getCustomerName($customer),
            'rp_token' => self::PREVIEW_RP_TOKEN,
        ]);

        return [
            'customer' => $customerData,
            'store' => $this->resolveStore($storeId),
        ];
    }

    private function resolveStore(int $storeId): ?StoreInterface
    {
        try {
            return $this->storeManager->getStore($storeId);
        } catch (Throwable $e) {
            return null;
        }
    }
}
