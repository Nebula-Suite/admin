<?php

declare(strict_types=1);

namespace Nebula\Passkey\Model;

use Magento\Framework\Exception\CouldNotDeleteException;
use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\Exception\NoSuchEntityException;
use Nebula\Passkey\Api\V1\CustomerCredentialRepositoryInterface;
use Nebula\Passkey\Api\V1\Data\CustomerCredentialInterface;
use Nebula\Passkey\Model\ResourceModel\CustomerCredential as ResourceModel;
use Nebula\Passkey\Model\ResourceModel\CustomerCredential\Collection;
use Nebula\Passkey\Model\ResourceModel\CustomerCredential\CollectionFactory;

class CustomerCredentialRepository implements CustomerCredentialRepositoryInterface
{
    public function __construct(
        private readonly CustomerCredentialFactory $credentialFactory,
        private readonly ResourceModel $resourceModel,
        private readonly CollectionFactory $collectionFactory
    ) {
    }

    public function getById(int $entityId): CustomerCredentialInterface
    {
        $credential = $this->credentialFactory->create();
        $this->resourceModel->load($credential, $entityId);
        if (!$credential->getEntityId()) {
            throw new NoSuchEntityException(__('Passkey with ID "%1" not found.', $entityId));
        }
        return $credential;
    }

    public function getByCredentialId(string $credentialId): CustomerCredentialInterface
    {
        $credential = $this->credentialFactory->create();
        $this->resourceModel->load($credential, $credentialId, 'credential_id');
        if (!$credential->getEntityId()) {
            throw new NoSuchEntityException(__('Passkey not found.'));
        }
        return $credential;
    }

    /**
     * @return CustomerCredentialInterface[]
     */
    public function getByCustomerId(int $customerId): array
    {
        /** @var Collection $collection */
        $collection = $this->collectionFactory->create();
        $collection->addFieldToFilter('customer_id', $customerId);
        $collection->setOrder('created_at', 'DESC');

        /** @var CustomerCredentialInterface[] $items */
        $items = array_values($collection->getItems());

        return $items;
    }

    public function save(CustomerCredentialInterface $credential): CustomerCredentialInterface
    {
        try {
            $this->resourceModel->save($this->asModel($credential));
        } catch (\Exception $e) {
            throw new CouldNotSaveException(__('Could not save passkey: %1', $e->getMessage()));
        }
        return $credential;
    }

    public function delete(CustomerCredentialInterface $credential): bool
    {
        try {
            $this->resourceModel->delete($this->asModel($credential));
        } catch (\Exception $e) {
            throw new CouldNotDeleteException(__('Could not delete passkey: %1', $e->getMessage()));
        }
        return true;
    }

    public function countByCustomerId(int $customerId): int
    {
        /** @var Collection $collection */
        $collection = $this->collectionFactory->create();
        $collection->addFieldToFilter('customer_id', $customerId);
        return $collection->getSize();
    }

    /**
     * The resource model persists AbstractModel; the service contract speaks the interface.
     */
    private function asModel(CustomerCredentialInterface $credential): CustomerCredential
    {
        if (!$credential instanceof CustomerCredential) {
            throw new CouldNotSaveException(
                __('A passkey credential must be a %1 to be persisted.', CustomerCredential::class)
            );
        }

        return $credential;
    }
}
