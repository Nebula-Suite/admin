<?php

declare(strict_types=1);

namespace Nebula\Roles\Plugin;

use Magento\AsynchronousOperations\Api\Data\OperationInterface;
use Magento\AsynchronousOperations\Model\ConfigInterface as AsyncConfig;
use Magento\AsynchronousOperations\Model\OperationProcessor;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Attribute\Backend\Consumer as AttributeConsumer;
use Magento\Catalog\Model\ProductRepository;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\MessageQueue\MessageEncoder;
use Nebula\Roles\Model\ActingUser;

/**
 * A queue consumer has no signed-in user, so a queued product change is checked against the rights of the
 * user who queued it.
 */
class RunJobAsItsUser
{
    public function __construct(
        private readonly ActingUser $actingUser,
        private readonly MessageEncoder $messageEncoder,
        private readonly ResourceConnection $resource,
        private readonly ProductRepositoryInterface $productRepository
    ) {
    }

    /**
     * @param mixed $message encoded for asynchronous and bulk web API calls, decoded for core's mass update
     */
    public function aroundProcess(
        OperationProcessor|AttributeConsumer $subject,
        callable $proceed,
        mixed $message
    ): mixed {
        $operation = $message instanceof OperationInterface
            ? $message
            : $this->messageEncoder->decode(AsyncConfig::SYSTEM_TOPIC_NAME, $message);

        [$userId, $userType] = $this->userOf((string) $operation->getBulkUuid());

        // Products kept from an earlier job would be compared with what was stored back then.
        if ($userId !== null && $this->productRepository instanceof ProductRepository) {
            $this->productRepository->cleanCache();
        }

        return $this->actingUser->runJob($userId, $userType, static fn (): mixed => $proceed($message));
    }

    /**
     * @return array{0: int|null, 1: int|null}
     */
    private function userOf(string $bulkUuid): array
    {
        $connection = $this->resource->getConnection();
        $row = $connection->fetchRow(
            $connection->select()
                ->from($this->resource->getTableName('magento_bulk'), ['user_id', 'user_type'])
                ->where('uuid = ?', $bulkUuid)
        );

        return empty($row['user_id']) ? [null, null] : [(int) $row['user_id'], (int) $row['user_type']];
    }
}
