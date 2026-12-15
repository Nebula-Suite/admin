<?php

declare(strict_types=1);

namespace Nebula\Store\Model\DataProvider;

use Magento\Framework\App\RequestInterface;
use Magento\Theme\Model\Design\Config\DataProvider\DataLoader;
use Nebula\Component\Api\V1\DataProviderInterface;

/**
 * Form data provider for the Design Configuration edit page (theme/design_config/edit).
 *
 * Design configuration is scope-based (scope = default | websites | stores, plus scope_id),
 * not entity-id based. This reuses Magento's own {@see DataLoader} so values, fallback
 * inheritance and session-persisted unsaved data behave exactly like the native form, then
 * flattens the `[$scope]` envelope into the flat field map the Nebula form renders and the
 * native `theme/design_config/save` controller expects. It also surfaces `scope`/`scope_id`
 * so the form posts them straight back to that controller.
 */
class DesignConfigFormProvider implements DataProviderInterface
{
    public function __construct(
        private readonly DataLoader $dataLoader,
        private readonly RequestInterface $request
    ) {
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function getData(array $config, array $params = []): array
    {
        $scope = (string) ($this->request->getParam('scope') ?: 'default');
        $scopeId = $this->request->getParam('scope_id');

        // DataLoader reads scope/scope_id from the request itself and returns [$scope => [...]].
        $loaded = $this->dataLoader->getData();
        $data = isset($loaded[$scope]) && is_array($loaded[$scope]) ? $loaded[$scope] : [];

        // Ensure the scope identifiers are present so the form can post them to the save controller.
        $data['scope'] = $scope;
        $data['scope_id'] = $scopeId !== null ? (string) $scopeId : '';

        return $data;
    }
}
