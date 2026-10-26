<?php

declare(strict_types=1);

namespace Nebula\Passkey\Model;

use Magento\Framework\Model\AbstractModel;
use Nebula\Passkey\Api\V1\Data\CustomerCredentialInterface;
use Nebula\Passkey\Model\ResourceModel\CustomerCredential as ResourceModel;

class CustomerCredential extends AbstractModel implements CustomerCredentialInterface
{
    protected $_eventPrefix = 'nebula_passkey_customer_credential';

    protected function _construct(): void
    {
        $this->_init(ResourceModel::class);
    }

    public function getEntityId(): ?int
    {
        $value = $this->getData(self::ENTITY_ID);
        return $value !== null ? (int) $value : null;
    }

    public function getCustomerId(): int
    {
        return (int) $this->getData(self::CUSTOMER_ID);
    }

    public function setCustomerId(int $customerId): self
    {
        return $this->setData(self::CUSTOMER_ID, $customerId);
    }

    public function getWebsiteId(): int
    {
        return (int) $this->getData(self::WEBSITE_ID);
    }

    public function setWebsiteId(int $websiteId): self
    {
        return $this->setData(self::WEBSITE_ID, $websiteId);
    }

    public function getCredentialId(): string
    {
        return (string) $this->getData(self::CREDENTIAL_ID);
    }

    public function setCredentialId(string $credentialId): self
    {
        return $this->setData(self::CREDENTIAL_ID, $credentialId);
    }

    public function getPublicKey(): string
    {
        return (string) $this->getData(self::PUBLIC_KEY);
    }

    public function setPublicKey(string $publicKey): self
    {
        return $this->setData(self::PUBLIC_KEY, $publicKey);
    }

    public function getUserHandle(): string
    {
        return (string) $this->getData(self::USER_HANDLE);
    }

    public function setUserHandle(string $userHandle): self
    {
        return $this->setData(self::USER_HANDLE, $userHandle);
    }

    public function getSignCount(): int
    {
        return (int) $this->getData(self::SIGN_COUNT);
    }

    public function setSignCount(int $signCount): self
    {
        return $this->setData(self::SIGN_COUNT, $signCount);
    }

    public function getTransports(): ?string
    {
        return $this->getData(self::TRANSPORTS);
    }

    public function setTransports(?string $transports): self
    {
        return $this->setData(self::TRANSPORTS, $transports);
    }

    public function getFriendlyName(): string
    {
        return (string) $this->getData(self::FRIENDLY_NAME);
    }

    public function setFriendlyName(string $friendlyName): self
    {
        return $this->setData(self::FRIENDLY_NAME, $friendlyName);
    }

    public function getAaguid(): ?string
    {
        return $this->getData(self::AAGUID);
    }

    public function setAaguid(?string $aaguid): self
    {
        return $this->setData(self::AAGUID, $aaguid);
    }

    public function getCreatedAt(): string
    {
        return (string) $this->getData(self::CREATED_AT);
    }

    public function getLastUsedAt(): ?string
    {
        return $this->getData(self::LAST_USED_AT);
    }

    public function setLastUsedAt(?string $lastUsedAt): self
    {
        return $this->setData(self::LAST_USED_AT, $lastUsedAt);
    }
}
