<?php

declare(strict_types=1);

namespace Nebula\Passkey\Test\Unit\Model\Challenge;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\TestCase;
use Nebula\Passkey\Model\Challenge\Store;

/**
 * Single use of a WebAuthn challenge, which is the property that makes an assertion unreplayable.
 *
 * `consume()` used to SELECT the row, then DELETE it, then return the payload. Two requests
 * arriving together both saw the row and both were handed the same challenge; the second delete
 * simply removed nothing. A replayed assertion only had to land inside that window.
 *
 * The oracle is the number of rows the DELETE claimed, because that is the mechanism: the delete
 * is what makes the caller the one and only consumer. Asserting "the second call throws" against a
 * real database would observe the symptom and would pass on the old code too, since a sequential
 * second call did find the row already gone. The bug was never sequential.
 */
class StoreTest extends TestCase
{
    private const TOKEN = 'e6f1c0d2ab3499f7';

    /**
     * The control. A caller that claims the row gets the payload, or every other test here would
     * be satisfied by a consume() that always threw.
     */
    public function testReturnsTheChallengeToTheCallerThatClaimsIt(): void
    {
        $store = $this->store(fetched: '{"challenge":"abc"}', rowsDeleted: 1);

        $this->assertSame('{"challenge":"abc"}', $store->consume(self::TOKEN));
    }

    /**
     * The concurrency case, expressed as what the database reports: this caller read the row, and
     * then claimed nothing, because another request got there first. Handing back the payload here
     * is exactly the replay the delete exists to prevent.
     */
    public function testRefusesTheCallerThatReadTheRowButDidNotClaimIt(): void
    {
        $store = $this->store(fetched: '{"challenge":"abc"}', rowsDeleted: 0);

        $this->expectException(LocalizedException::class);
        $store->consume(self::TOKEN);
    }

    public function testRefusesAnUnknownOrExpiredToken(): void
    {
        $store = $this->store(fetched: false, rowsDeleted: 0);

        $this->expectException(LocalizedException::class);
        $store->consume(self::TOKEN);
    }

    /**
     * The expiry has to be asserted on the DELETE and not only on the SELECT, or a challenge that
     * expires between the two statements is still claimable. Observed as the where-clause the
     * delete was actually given, rather than inferred from behaviour.
     */
    public function testClaimsOnlyRowsThatHaveNotExpired(): void
    {
        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('select')->willReturn($this->select());
        $connection->method('fetchOne')->willReturn('{"challenge":"abc"}');

        $captured = null;
        $connection->expects($this->once())
            ->method('delete')
            ->willReturnCallback(function ($table, $where) use (&$captured) {
                $captured = $where;
                return 1;
            });

        $this->store(connection: $connection)->consume(self::TOKEN);

        $this->assertIsArray($captured);
        $this->assertArrayHasKey('challenge_token = ?', $captured);
        $this->assertArrayHasKey(
            'expires_at > ?',
            $captured,
            'The delete must re-assert the expiry, or a row that expires mid-request is still claimable.'
        );
    }

    /**
     * `cleanup()` existed from the start and nothing ever called it, so the table only ever grew.
     * It now reports what it removed, which is what the cron job logs.
     */
    public function testCleanupReportsHowManyExpiredRowsItRemoved(): void
    {
        $connection = $this->createMock(AdapterInterface::class);
        $connection->expects($this->once())
            ->method('delete')
            ->willReturn(42);

        $this->assertSame(42, $this->store(connection: $connection)->cleanup());
    }

    private function store(
        string|false $fetched = false,
        int $rowsDeleted = 0,
        ?AdapterInterface $connection = null
    ): Store {
        if ($connection === null) {
            $connection = $this->createStub(AdapterInterface::class);
            $connection->method('select')->willReturn($this->select());
            $connection->method('fetchOne')->willReturn($fetched);
            $connection->method('delete')->willReturn($rowsDeleted);
        }

        $resource = $this->createStub(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturn('admin_passkey_challenge');

        return new Store($resource);
    }

    private function select(): Select
    {
        $select = $this->createStub(Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('where')->willReturnSelf();

        return $select;
    }
}
