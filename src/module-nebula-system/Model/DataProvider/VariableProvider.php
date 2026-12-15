<?php

declare(strict_types=1);

namespace Nebula\System\Model\DataProvider;

use Magento\Variable\Model\VariableFactory;
use Nebula\Component\Api\V1\DataProviderInterface;

/**
 * Loads a custom variable into the NebulaForm fields.
 *
 * Field keys match core's save controller, which takes `getPost('variable')`
 * wholesale into `setData()` and sets `variable_id` itself from the route — so
 * the form never posts an id and the stock controller is unchanged.
 *
 * Core's `use_default_value` select is deliberately absent: it only appears for
 * a store-scoped variable, and this route cannot reach one.
 */
class VariableProvider implements DataProviderInterface
{
    public function __construct(
        private readonly VariableFactory $variableFactory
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

        $variable = $this->variableFactory->create()->load((int) $entityId);

        if (!$variable->getId()) {
            return [];
        }

        return [
            'variable_id' => $variable->getId(),
            'code' => (string) $variable->getCode(),
            'name' => (string) $variable->getName(),
            'html_value' => (string) $variable->getData('html_value'),
            'plain_value' => (string) $variable->getData('plain_value'),
        ];
    }
}
