<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Model\Data;

use Magento\Framework\Api\AbstractSimpleObject;
use Nebula\LandingPage\Api\V1\Data\StoreUrlKeyInterface;

class StoreUrlKey extends AbstractSimpleObject implements StoreUrlKeyInterface
{
    public function getStoreId(): int
    {
        return (int) $this->_get(self::STORE_ID);
    }

    public function setStoreId(int $storeId): self
    {
        return $this->setData(self::STORE_ID, $storeId);
    }

    public function getUrlKey(): string
    {
        return (string) $this->_get(self::URL_KEY);
    }

    public function setUrlKey(string $urlKey): self
    {
        return $this->setData(self::URL_KEY, $urlKey);
    }
}
