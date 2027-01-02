<?php

declare(strict_types=1);

namespace Nebula\Roles\Test\Unit\Plugin;

use Magento\AsynchronousOperations\Api\Data\OperationInterface;
use Magento\AsynchronousOperations\Model\OperationProcessor;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Attribute\Backend\Consumer;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\MessageQueue\MessageEncoder;
use Nebula\Roles\Model\ActingUser;
use Nebula\Roles\Plugin\RunJobAsItsUser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RunJobAsItsUserTest extends TestCase
{
    /**
     * @return array<string, array{0: array<string, string|null>|false, 1: int|null, 2: int|null}>
     */
    public static function bulks(): array
    {
        return [
            'an admin user' => [['user_id' => '5', 'user_type' => '2'], 5, 2],
            'nobody, a cron job for example' => [['user_id' => null, 'user_type' => '2'], null, null],
            'a bulk that is gone' => [false, null, null],
        ];
    }

    /**
     * @param array<string, string|null>|false $row
     */
    #[DataProvider('bulks')]
    public function testAJobRunsAsTheUserOfItsBulk(array|false $row, ?int $userId, ?int $userType): void
    {
        $operation = $this->createStub(OperationInterface::class);
        $operation->method('getBulkUuid')->willReturn('uuid');

        $seen = [];
        $run = static function (mixed $message) use (&$seen): void {
            $seen[] = $message;
        };
        $plugin = $this->plugin($row, $userId, $userType, $operation);
        $plugin->aroundProcess($this->createStub(OperationProcessor::class), $run, 'encoded');
        $plugin->aroundProcess($this->createStub(Consumer::class), $run, $operation);

        self::assertSame(['encoded', $operation], $seen);
    }

    /**
     * @param array<string, string|null>|false $row
     */
    private function plugin(
        array|false $row,
        ?int $userId,
        ?int $userType,
        OperationInterface $operation
    ): RunJobAsItsUser {
        $user = $this->createMock(ActingUser::class);
        $user->expects(self::exactly(2))->method('runJob')
            ->with($userId, $userType)
            ->willReturnCallback(static fn (?int $id, ?int $type, callable $job): mixed => $job());
        $encoder = $this->createStub(MessageEncoder::class);
        $encoder->method('decode')->willReturn($operation);
        $select = $this->createStub(Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('where')->willReturnSelf();
        $connection = $this->createStub(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        $connection->method('fetchRow')->willReturn($row);
        $resource = $this->createStub(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);

        return new RunJobAsItsUser($user, $encoder, $resource, $this->createStub(ProductRepositoryInterface::class));
    }
}
