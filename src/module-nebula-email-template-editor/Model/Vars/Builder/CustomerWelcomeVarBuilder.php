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
 * {@see \Magento\Customer\Model\AccountManagement::sendNewAccountEmail()}
 * (`customer`, `back_url`, `store`) so a "new account" welcome-email preview
 * matches what the customer would actually receive. The `confirmation` key is a
 * NON-FUNCTIONAL placeholder, NEVER the customer's real account-confirmation key:
 * like the reset token, a preview must not surface a live bearer credential (the
 * real key would render a working "confirm account" link anyone could use).
 */
class CustomerWelcomeVarBuilder implements VarBuilderInterface
{
    /** A deliberately fake confirmation key — the preview confirm link is intentionally non-functional. */
    private const PREVIEW_CONFIRMATION = 'preview-confirmation-not-a-real-key';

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
            $customer = $this->customerRepository->getById((int) $recordId);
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
            'confirmation' => self::PREVIEW_CONFIRMATION,
        ]);

        return [
            'customer' => $customerData,
            'back_url' => '',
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
