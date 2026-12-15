<?php

declare(strict_types=1);

namespace Vendor\Module\Model;

use Magento\Framework\Model\AbstractModel;
use Vendor\Module\Api\Data\CountryInterface;
use Vendor\Module\Model\ResourceModel\Country as CountryResource;

class Country extends AbstractModel implements CountryInterface
{
    protected function _construct(): void
    {
        $this->_init(CountryResource::class);
    }

    public function getCode(): ?string
    {
        $value = $this->getData(self::CODE);
        return $value === null ? null : (string) $value;
    }

    public function setCode(string $code): self
    {
        return $this->setData(self::CODE, $code);
    }

    public function getName(): ?string
    {
        $value = $this->getData(self::NAME);
        return $value === null ? null : (string) $value;
    }

    public function setName(string $name): self
    {
        return $this->setData(self::NAME, $name);
    }

    public function getIsActive(): ?bool
    {
        $value = $this->getData(self::IS_ACTIVE);
        return $value === null ? null : (bool) $value;
    }

    public function setIsActive(bool $isActive): self
    {
        return $this->setData(self::IS_ACTIVE, $isActive);
    }
}
