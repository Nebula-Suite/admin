<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Product;

use Magento\AsynchronousOperations\Api\Data\OperationInterfaceFactory;
use Magento\Authorization\Model\UserContextInterface;
use Magento\Framework\Bulk\BulkManagementInterface;
use Magento\Framework\Bulk\OperationInterface;
use Magento\Framework\DataObject\IdentityGeneratorInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Serialize\SerializerInterface;

/**
 * Schedules the queued half of a bulk save as one bulk of operations, the steps the attribute part
 * ({@see BulkAttributeSaver}) and the inventory part ({@see BulkInventoryUpdater}) share. Each caller keeps its
 * own payload: the attribute part's is the shape core's `product_action_attribute.*` consumers read.
 */
class BulkOperationScheduler
{
    public function __construct(
        private readonly BulkManagementInterface $bulkManagement,
        private readonly OperationInterfaceFactory $operationFactory,
        private readonly IdentityGeneratorInterface $identityService,
        private readonly SerializerInterface $serializer,
        private readonly UserContextInterface $userContext
    ) {
    }

    /**
     * Schedule one open operation per message under a single bulk owned by the current admin user.
     * Nothing is scheduled for an empty list.
     *
     * @param string $description the bulk's title in the Bulk Actions log
     * @param list<array{topic: string, payload: array<string, mixed>}> $messages
     * @return void
     * @throws LocalizedException when the bulk cannot be scheduled
     */
    public function schedule(string $description, array $messages): void
    {
        if ($messages === []) {
            return;
        }
        $bulkUuid = $this->identityService->generateId();
        $operations = [];
        foreach ($messages as $message) {
            $operations[] = $this->operationFactory->create([
                'data' => [
                    'bulk_uuid' => $bulkUuid,
                    'topic_name' => $message['topic'],
                    'serialized_data' => $this->serializer->serialize($message['payload']),
                    'status' => OperationInterface::STATUS_TYPE_OPEN,
                ],
            ]);
        }
        $scheduled = $this->bulkManagement->scheduleBulk(
            $bulkUuid,
            $operations,
            $description,
            $this->userContext->getUserId()
        );
        if (!$scheduled) {
            throw new LocalizedException(__('Something went wrong while processing the request.'));
        }
    }
}
