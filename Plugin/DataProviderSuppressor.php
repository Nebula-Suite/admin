<?php

declare(strict_types=1);

namespace Nebula\UiBridge\Plugin;

use Magento\Ui\DataProvider\AbstractDataProvider;
use Nebula\UiBridge\Model\State;

/**
 * Around plugin on \Magento\Ui\DataProvider\AbstractDataProvider that returns
 * an empty result shape (or a no-row collection) while the bridge is in a
 * runtime transform pass. Keeps DB calls out of the schema-only walk we run
 * inside {@see \Nebula\UiBridge\Plugin\UiComponentDispatcher}.
 */
class DataProviderSuppressor
{
    public function __construct(
        private readonly State $state
    ) {
    }

    /**
     * @param \Magento\Ui\DataProvider\AbstractDataProvider $subject
     * @param callable $proceed
     * @return array<string, mixed>
     */
    public function aroundGetData(AbstractDataProvider $subject, callable $proceed): array
    {
        if ($this->state->isSuppressing()) {
            return ['totalRecords' => 0, 'items' => []];
        }

        // Some real Magento DataProviders return null from getData() in edge
        // cases (e.g. when the request lacks an entity ID). Coerce to empty
        // array so the strict :array return type doesn't TypeError.
        $result = $proceed();
        return is_array($result) ? $result : ['totalRecords' => 0, 'items' => []];
    }

    /**
     * @param \Magento\Ui\DataProvider\AbstractDataProvider $subject
     * @param callable $proceed
     * @return mixed
     */
    public function aroundGetCollection(AbstractDataProvider $subject, callable $proceed)
    {
        if ($this->state->isSuppressing()) {
            $collection = $proceed();
            // Pull no rows but keep the object so consumers don't NPE.
            if (is_object($collection) && method_exists($collection, 'addFieldToFilter')) {
                $collection->addFieldToFilter('1', ['eq' => '0']);
            }

            return $collection;
        }

        return $proceed();
    }
}
