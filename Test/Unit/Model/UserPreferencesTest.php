<?php

declare(strict_types=1);

namespace Nebula\Merchandiser\Test\Unit\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\User\Model\User;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Nebula\Component\Test\Unit\Double\AdminAuthSession;
use Nebula\Merchandiser\Model\Config;
use Nebula\Merchandiser\Model\Preference\UserPreferences;

/**
 * A preference narrows the global config; it never widens it. Everything here
 * is about a stored row, a hand-edited table or a forged POST not being able to
 * produce an illegal value.
 */
class UserPreferencesTest extends TestCase
{
    public function testAnAdminWithNoStoredRowGetsTheGlobalDefaults(): void
    {
        $prefs = $this->preferences(userId: 7, stored: '');

        self::assertSame([
            'grid_columns' => 4,
            'page_size' => 24,
            'search_min_query_length' => 3,
            'add_to_top' => true,
            'search_include_assigned' => true,
            'search_include_disabled' => false,
            'search_include_invisible' => false,
        ], $prefs->effective());
    }

    public function testStoredOverridesWinOverTheGlobalDefaults(): void
    {
        $prefs = $this->preferences(userId: 7, stored: '{"page_size":48,"add_to_top":false}');

        $effective = $prefs->effective();

        self::assertSame(48, $effective['page_size']);
        self::assertFalse($effective['add_to_top']);
        self::assertSame(4, $effective['grid_columns'], 'unset keys still come from config');
    }

    /**
     * The row is data, not a contract. A page size of 100000 in the table is a
     * wide page, not an outage.
     */
    public function testAnIllegalStoredValueIsClampedOnTheWayOut(): void
    {
        $prefs = $this->preferences(userId: 7, stored: '{"page_size":100000,"grid_columns":0}');

        $effective = $prefs->effective();

        self::assertSame(100, $effective['page_size']);
        self::assertSame(1, $effective['grid_columns']);
    }

    public function testCorruptStoredJsonFallsBackToTheDefaultsRatherThanFailing(): void
    {
        $prefs = $this->preferences(userId: 7, stored: 'not json at all');

        self::assertSame(24, $prefs->effective()['page_size']);
    }

    public function testSavingClampsAndDropsUnknownKeys(): void
    {
        $connection = $this->connection('');
        $connection->expects(self::once())
            ->method('insertOnDuplicate')
            ->with(
                'nebula_merchandiser_preference',
                self::callback(static function (array $row): bool {
                    $config = json_decode((string) $row['config'], true);

                    return $row['admin_user_id'] === 7
                        && $config['page_size'] === 100
                        && $config['grid_columns'] === 8
                        && !array_key_exists('nonsense', $config);
                }),
                ['config']
            );

        $prefs = $this->preferences(userId: 7, stored: '', connection: $connection);

        $saved = $prefs->save(['page_size' => 4000, 'grid_columns' => 99, 'nonsense' => 'x']);

        self::assertSame(100, $saved['page_size']);
        self::assertSame(8, $saved['grid_columns']);
    }

    /**
     * No admin session (a CLI probe, an expired login) must not be the reason a
     * page fails. The caller still gets a usable set.
     */
    public function testWithNoSignedInAdminNothingIsStoredAndTheGlobalSetIsReturned(): void
    {
        $connection = $this->connection('');
        $connection->expects(self::never())->method('insertOnDuplicate');

        $prefs = $this->preferences(userId: 0, stored: '', connection: $connection);

        self::assertSame(24, $prefs->save(['page_size' => 48])['page_size']);
    }

    public function testSearchSwitchesCanBeTurnedOffButNeverOnBeyondTheGlobalConfig(): void
    {
        $prefs = $this->preferences(
            userId: 7,
            stored: '{"search_include_assigned":false,"search_include_disabled":true,"search_include_invisible":true}'
        );

        $effective = $prefs->effective();

        self::assertFalse($effective['search_include_assigned'], 'global on, admin narrows it off');
        self::assertFalse($effective['search_include_disabled'], 'global off, admin cannot widen it');
        self::assertFalse($effective['search_include_invisible'], 'global off, admin cannot widen it');
    }

    public function testTheMinimumQueryLengthCanBeRaisedButNotLoweredBelowTheGlobalOne(): void
    {
        self::assertSame(
            6,
            $this->preferences(userId: 7, stored: '{"search_min_query_length":6}')
                ->effective()['search_min_query_length']
        );
        self::assertSame(
            3,
            $this->preferences(userId: 7, stored: '{"search_min_query_length":1}')
                ->effective()['search_min_query_length']
        );
    }

    public function testAddingToTheBottomIsAFreeChoice(): void
    {
        self::assertFalse(
            $this->preferences(userId: 7, stored: '{"add_to_top":false}')->effective()['add_to_top']
        );
    }

    public function testLimitsExposeTheGlobalConfig(): void
    {
        self::assertSame(
            [
                'search_min_query_length' => 3,
                'search_include_assigned' => true,
                'search_include_disabled' => false,
                'search_include_invisible' => false,
            ],
            $this->preferences(userId: 7, stored: '')->limits()
        );
    }

    private function connection(string $stored): AdapterInterface&MockObject
    {
        $select = $this->createStub(Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('where')->willReturnSelf();

        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        $connection->method('fetchOne')->willReturn($stored);

        return $connection;
    }

    private function preferences(
        int $userId,
        string $stored,
        ?AdapterInterface $connection = null
    ): UserPreferences {
        $connection ??= $this->connection($stored);

        $resource = $this->createStub(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturnArgument(0);

        // Session::getUser() is answered by SessionManager::__call(), so it
        // cannot be stubbed directly. AdminAuthSession declares it; the same
        // double the saved-views tests use.
        $session = $this->createStub(AdminAuthSession::class);
        if ($userId > 0) {
            $user = $this->createStub(User::class);
            $user->method('getId')->willReturn($userId);
            $session->method('getUser')->willReturn($user);
        } else {
            $session->method('getUser')->willReturn(null);
        }

        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturn(null);

        return new UserPreferences($resource, $session, new Config($scopeConfig));
    }
}
