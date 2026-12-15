<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\DataProvider;

use Magento\CheckoutAgreements\Model\AgreementFactory;
use Nebula\Component\Api\V1\DataProviderInterface;

/**
 * Loads a checkout agreement (Terms and Conditions) into the NebulaForm fields.
 * Field keys match the stock save controller (which does setData($postValue)),
 * so the converted form posts to the stock checkout/agreement/save unchanged.
 * The resource model's _afterLoad populates 'stores' with the assigned store
 * view ids, so getStores() returns them for the multiselect.
 */
class CheckoutAgreementProvider implements DataProviderInterface
{
    public function __construct(
        private readonly AgreementFactory $agreementFactory
    ) {
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function getData(array $config, array $params = []): array
    {
        $entityId = $params['entityId'] ?? null;

        if ($entityId === null) {
            return [];
        }

        $agreement = $this->agreementFactory->create()->load((int) $entityId);

        if (!$agreement->getId()) {
            return [];
        }

        return [
            'agreement_id' => $agreement->getId(),
            'name' => $agreement->getName(),
            'is_active' => (string) $agreement->getIsActive(),
            'is_html' => (string) $agreement->getIsHtml(),
            'mode' => (string) $agreement->getMode(),
            'stores' => $agreement->getStores(),
            'checkbox_text' => $agreement->getCheckboxText(),
            'content' => $agreement->getContent(),
            'content_height' => $agreement->getContentHeight(),
        ];
    }
}
