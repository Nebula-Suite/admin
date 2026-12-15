<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\DataProvider;

use Magento\Framework\Registry;
use Magento\Integration\Api\IntegrationServiceInterface;
use Magento\Integration\Controller\Adminhtml\Integration as IntegrationController;
use Nebula\Component\Api\V1\FormDataProviderInterface;

/**
 * Form data for an API integration.
 *
 * Reads the registry before the stored record, because core stashes the
 * submitted values there when a save fails so the re-rendered form still shows
 * what the admin typed. Skipping that would silently discard their work on the
 * one path where it matters most.
 *
 * `current_password` is never populated: it is the identity check the save
 * demands, not a stored value.
 */
class IntegrationProvider implements FormDataProviderInterface
{
    public function __construct(
        private readonly IntegrationServiceInterface $integrationService,
        private readonly Registry $registry
    ) {
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function getData(array $config, array $params = []): array
    {
        $restored = $this->registry->registry(IntegrationController::REGISTRY_KEY_CURRENT_INTEGRATION);
        if (is_object($restored) && method_exists($restored, 'getData')) {
            $restored = $restored->getData();
        }

        if (is_array($restored) && $restored !== []) {
            return $this->shape($restored);
        }

        $entityId = (int) ($params['entityId'] ?? 0);
        if ($entityId === 0) {
            return [];
        }

        try {
            $integration = $this->integrationService->get($entityId);
        } catch (\Throwable) {
            return [];
        }

        return $this->shape((array) $integration->getData());
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function shape(array $data): array
    {
        return [
            'integration_id' => (string) ($data['integration_id'] ?? ''),
            'name' => (string) ($data['name'] ?? ''),
            'email' => (string) ($data['email'] ?? ''),
            'endpoint' => (string) ($data['endpoint'] ?? ''),
            'identity_link_url' => (string) ($data['identity_link_url'] ?? ''),
        ];
    }
}
