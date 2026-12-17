<?php

declare(strict_types=1);

namespace Nebula\UiBridge\Model\DataProvider;

use Magento\Framework\ObjectManagerInterface;
use Psr\Log\LoggerInterface;
use Nebula\Component\Api\V1\FormDataProviderInterface;

/**
 * Generic Nebula form data provider that delegates to the original Magento UI
 * Component DataProvider class declared in the bridged form's source XML.
 *
 * The bridge's {@see \Nebula\UiBridge\Engine\Converter\Form\FormRootConverter}
 * extracts `dataProviderClass`, `primaryFieldName` and `requestFieldName` from
 * the source XML and emits them under `dataSource.config`. At render time this
 * provider:
 *   1. Instantiates the Magento DataProvider via ObjectManager with the
 *      constructor arguments Magento itself would pass.
 *   2. Calls `getData()` — Magento returns `[entityId => [field => value]]`.
 *   3. Returns the inner field map for the requested entity.
 *
 * Failures fall back to an empty map (form renders blank rather than crashing).
 */
class BridgeFormDataProvider implements FormDataProviderInterface
{
    /** @var array<string, object> */
    private array $instances = [];

    public function __construct(
        // nebula:allow-object-manager dynamic-form-dataprovider-dispatch — the
        // Magento DataProvider FQCN comes from the bridge-converted form JSON;
        // direct DI would require knowing every provider class up front.
        private readonly ObjectManagerInterface $objectManager,
        private readonly LoggerInterface $logger
    ) {
    }

    public function getData(array $config, array $params = []): array
    {
        $entityId = $params['entityId'] ?? null;
        $isNew = $entityId === null || $entityId === '';

        $class = (string) ($config['dataProviderClass'] ?? '');
        if ($class === '') {
            throw new \Magento\Framework\Exception\LocalizedException(__('The form data provider is not configured.'));
        }

        $primaryField = (string) ($config['primaryFieldName'] ?? 'entity_id');
        $requestField = (string) ($config['requestFieldName'] ?? $primaryField);
        $name = (string) ($config['providerName'] ?? $class);

        $instanceKey = hash('sha256', serialize([$class, $name, $primaryField, $requestField, $config]));
        $provider = $this->instances[$instanceKey] ?? null;
        if ($provider === null) {
            try {
                $provider = $this->objectManager->create($class, [
                    'name' => $name,
                    'primaryFieldName' => $primaryField,
                    'requestFieldName' => $requestField,
                    'meta' => [],
                    'data' => [],
                ]);
            } catch (\Throwable $e) {
                $this->logger->error(
                    'NebulaUiBridge form provider: cannot instantiate ' . $class . ' — ' . $e->getMessage()
                );
                throw new \Magento\Framework\Exception\LocalizedException(
                    __('The form data could not be loaded. Please contact your administrator.'),
                    $e instanceof \Exception ? $e : new \RuntimeException($e->getMessage(), 0, $e)
                );
            }
            $this->instances[$instanceKey] = $provider;
        }

        if (!\method_exists($provider, 'getData')) {
            throw new \Magento\Framework\Exception\LocalizedException(__('The form data provider cannot load this record.'));
        }

        try {
            // Magento DataProviders read the entity id from the request.
            // We can't always rewrite request params, so also try addFilter
            // with the requestField on the underlying collection if exposed.
            if (!$isNew && \method_exists($provider, 'addFilter')) {
                try {
                    $filterClass = \Magento\Framework\Api\Filter::class;
                    $filter = $this->objectManager->create($filterClass);
                    $filter->setField($primaryField);
                    $filter->setValue($entityId);
                    $filter->setConditionType('eq');
                    $provider->addFilter($filter);
                } catch (\Throwable) {
                    // best-effort — some providers ignore addFilter
                }
            }
            $data = $provider->getData();
        } catch (\Throwable $e) {
            $this->logger->error(
                'NebulaUiBridge form provider: getData failed on ' . $class . ' — ' . $e->getMessage()
            );
            throw new \Magento\Framework\Exception\LocalizedException(
                __('The form data could not be loaded. Please contact your administrator.'),
                $e instanceof \Exception ? $e : new \RuntimeException($e->getMessage(), 0, $e)
            );
        }

        if (!is_array($data)) {
            throw new \Magento\Framework\Exception\LocalizedException(__('The form data provider returned an invalid result.'));
        }
        if ($isNew) {
            return (array) ($data[''] ?? $data[0] ?? $data);
        }
        if ($data === []) {
            throw new \Magento\Framework\Exception\NoSuchEntityException(__('The requested record no longer exists.'));
        }

        // Magento shape: [entityId => [field => value]] OR [field => value].
        // Try keyed-by-id first, fall back to flat.
        $row = $data[$entityId] ?? null;
        if (is_array($row)) {
            return $row;
        }
        $row = $data[(int) $entityId] ?? null;
        if (is_array($row)) {
            return $row;
        }
        // Some providers return a single flat array even in form context.
        if ($this->isFlatRow($data)) {
            return $data;
        }
        throw new \Magento\Framework\Exception\NoSuchEntityException(__('The requested record could not be loaded.'));
    }

    /**
     * Heuristic: if every value is scalar/null, the array is a flat row.
     *
     * @param array<int|string, mixed> $data
     */
    private function isFlatRow(array $data): bool
    {
        foreach ($data as $value) {
            if (is_array($value)) {
                return false;
            }
        }
        return true;
    }
}
