<?php

declare(strict_types=1);

namespace Nebula\Passkey\Model;

use Magento\Framework\Exception\CouldNotDeleteException;
use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\Exception\NoSuchEntityException;
use Nebula\Passkey\Api\V1\AdminCredentialRepositoryInterface;
use Nebula\Passkey\Api\V1\Data\AdminCredentialInterface;
use Nebula\Passkey\Model\ResourceModel\AdminCredential as ResourceModel;
use Nebula\Passkey\Model\ResourceModel\AdminCredential\Collection;
use Nebula\Passkey\Model\ResourceModel\AdminCredential\CollectionFactory;

class AdminCredentialRepository implements AdminCredentialRepositoryInterface
{
    public function __construct(
        private readonly AdminCredentialFactory $credentialFactory,
        private readonly ResourceModel $resourceModel,
        private readonly CollectionFactory $collectionFactory
    ) {}

    public function getById(int $entityId): AdminCredentialInterface
    {
        $credential = $this->credentialFactory->create();
        $this->resourceModel->load($credential, $entityId);
        if (!$credential->getEntityId()) {
            throw new NoSuchEntityException(__('Admin passkey credential with ID "%1" not found.', $entityId));
        }
        return $credential;
    }

    public function getByCredentialId(string $credentialId): AdminCredentialInterface
    {
        $credential = $this->credentialFactory->create();
        $this->resourceModel->load($credential, $credentialId, 'credential_id');
        if (!$credential->getEntityId()) {
            throw new NoSuchEntityException(__('Admin passkey credential not found.'));
        }
        return $credential;
    }

    /**
     * @return AdminCredentialInterface[]
     */
    public function getByAdminUserId(int $adminUserId): array
    {
        /** @var Collection $collection */
        $collection = $this->collectionFactory->create();
        $collection->addFieldToFilter('admin_user_id', $adminUserId);
        $collection->setOrder('created_at', 'DESC');

        /** @var AdminCredentialInterface[] $items */
        $items = array_values($collection->getItems());

        return $items;
    }

    public function save(AdminCredentialInterface $credential): AdminCredentialInterface
    {
        try {
            $this->resourceModel->save($this->asModel($credential));
        } catch (\Exception $e) {
            throw new CouldNotSaveException(__('Could not save admin passkey credential: %1', $e->getMessage()));
        }
        return $credential;
    }

    public function delete(AdminCredentialInterface $credential): bool
    {
        try {
            $this->resourceModel->delete($this->asModel($credential));
        } catch (\Exception $e) {
            throw new CouldNotDeleteException(__('Could not delete admin passkey credential: %1', $e->getMessage()));
        }
        return true;
    }

    /**
     * The resource model persists AbstractModel; the service contract speaks the interface.
     *
     * Every AdminCredentialInterface this module creates is an AdminCredential, because the DI
     * preference says so and the factory is the only way one is made. Saying that in code rather
     * than leaving it implied means a caller who hands in some other implementation gets a clear
     * refusal instead of a TypeError from inside Magento's resource layer.
     */
    private function asModel(AdminCredentialInterface $credential): AdminCredential
    {
        if (!$credential instanceof AdminCredential) {
            throw new CouldNotSaveException(
                __('An admin passkey credential must be a %1 to be persisted.', AdminCredential::class)
            );
        }

        return $credential;
    }

    public function deleteById(int $entityId): bool
    {
        return $this->delete($this->getById($entityId));
    }

    public function countByAdminUserId(int $adminUserId): int
    {
        /** @var Collection $collection */
        $collection = $this->collectionFactory->create();
        $collection->addFieldToFilter('admin_user_id', $adminUserId);
        return $collection->getSize();
    }
}
