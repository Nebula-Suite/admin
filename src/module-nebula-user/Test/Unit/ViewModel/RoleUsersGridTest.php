<?php

declare(strict_types=1);

namespace Nebula\User\Test\Unit\ViewModel;

use Magento\Authorization\Model\RoleFactory;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DataObject;
use Magento\User\Model\ResourceModel\User\CollectionFactory as UserCollectionFactory;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Nebula\User\ViewModel\RoleUsersGrid;

/**
 * The "Role Users" tab.
 *
 * The reason this is worth real tests: `getAssignedUserIds()` is emitted into
 * the `in_role_user_old` hidden, and stock's SaveRole controller diffs the
 * posted list against it to decide who to *remove* from the role. If this
 * returns an empty list when the role does have members, the diff reads as
 * "everyone was removed" and the save unassigns them. The failure is silent and
 * destructive, and it looks like the grid rendered fine.
 */
class RoleUsersGridTest extends TestCase
{
    /** @var list<string> */
    private array $logged = [];

    /** The collection handed to the last-built view model, for ordering assertions. */
    private ?object $collection = null;

    /** Counts `create()` calls, so memoisation can be asserted on behaviour. */
    private int $collectionsCreated = 0;

    /**
     * The user model's getters do not match its column names — `getUserName()`
     * reads `username`, `getFirstName()` reads `firstname`. A DataObject relying
     * on magic __call would look for `user_name` and return '' for everything,
     * so the mapping assertions would pass against nothing.
     *
     * @param array<string, mixed> $data
     */
    private function user(array $data): DataObject
    {
        return new class ($data) extends DataObject {
            public function getId(): mixed
            {
                return $this->_getData('user_id');
            }

            public function getUserName(): mixed
            {
                return $this->_getData('username');
            }

            public function getFirstName(): mixed
            {
                return $this->_getData('firstname');
            }

            public function getLastName(): mixed
            {
                return $this->_getData('lastname');
            }

            public function getIsActive(): mixed
            {
                return $this->_getData('is_active');
            }
        };
    }

    /**
     * @param list<DataObject>                       $users     admin users the collection yields
     * @param list<string>|\Throwable                $roleUsers what `Role::getRoleUsers()` answers
     * @param list<array<string, mixed>>             $roleRows  rows of the user -> role query
     */
    private function grid(
        array $users = [],
        array|\Throwable $roleUsers = [],
        array $roleRows = [],
        int $rid = 5
    ): RoleUsersGrid {
        $collection = new class ($users) extends \ArrayIterator {
            public string $orderedBy = '';

            public function setOrder(string $field, string $dir): self
            {
                $this->orderedBy = $field . ' ' . $dir;

                return $this;
            }
        };
        $this->collection = $collection;
        $this->collectionsCreated = 0;
        $userCollectionFactory = $this->createStub(UserCollectionFactory::class);
        $userCollectionFactory->method('create')->willReturnCallback(function () use ($collection): object {
            $this->collectionsCreated++;

            return $collection;
        });

        $role = new class ($roleUsers) extends DataObject {
            public function __construct(private array|\Throwable $roleUsers)
            {
                parent::__construct();
            }

            public function getRoleUsers(): array
            {
                if ($this->roleUsers instanceof \Throwable) {
                    throw $this->roleUsers;
                }

                return $this->roleUsers;
            }
        };
        $roleFactory = $this->createStub(RoleFactory::class);
        $roleFactory->method('create')->willReturn($role);

        // A fluent Select is enough: the view model only chains and never reads
        // the object back, so the adapter can key its answer off nothing.
        $select = new class {
            public function __call(string $name, array $args): self
            {
                return $this;
            }
        };
        $adapter = new class ($select, $roleRows) {
            public function __construct(private object $select, private array $rows)
            {
            }

            public function select(): object
            {
                return $this->select;
            }

            /** @return list<array<string, mixed>> */
            public function fetchAll(mixed $select): array
            {
                return $this->rows;
            }
        };
        $resource = $this->createStub(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($adapter);
        $resource->method('getTableName')->willReturn('authorization_role');

        $request = $this->createStub(RequestInterface::class);
        $request->method('getParam')->willReturn($rid);

        $logger = $this->createStub(LoggerInterface::class);
        $logger->method('error')->willReturnCallback(
            function (string|\Stringable $message): void {
                $this->logged[] = (string) $message;
            }
        );

        return new RoleUsersGrid($userCollectionFactory, $roleFactory, $resource, $request, $logger);
    }

    public function testAUserInTheRoleIsMarkedInRole(): void
    {
        $rows = $this->grid(
            [$this->user(['user_id' => 1, 'username' => 'ada']), $this->user(['user_id' => 2, 'username' => 'bob'])],
            ['1']
        )->getUsers();

        $this->assertTrue($rows[0]['in_role']);
        $this->assertFalse($rows[1]['in_role'], 'a user outside the role must not be pre-checked');
    }

    /**
     * Ids arrive from the DB as ints and from `getRoleUsers()` as strings. The
     * lookup is a string-keyed array_flip, so a loose comparison here would
     * quietly mark nobody as a member.
     */
    public function testMembershipMatchesAcrossIntAndStringIds(): void
    {
        $rows = $this->grid([$this->user(['user_id' => 7, 'username' => 'ada'])], [7])->getUsers();

        $this->assertTrue($rows[0]['in_role']);
    }

    public function testInactiveUsersAreStillListed(): void
    {
        $rows = $this->grid([
            $this->user(['user_id' => 1, 'username' => 'ada', 'is_active' => 1]),
            $this->user(['user_id' => 2, 'username' => 'bob', 'is_active' => 0]),
        ])->getUsers();

        $this->assertCount(2, $rows, 'an inactive admin is still assignable and must appear');
        $this->assertTrue($rows[0]['is_active']);
        $this->assertFalse($rows[1]['is_active']);
    }

    public function testEachUserCarriesTheRoleItCurrentlyBelongsTo(): void
    {
        $rows = $this->grid(
            [$this->user(['user_id' => 1, 'username' => 'ada']), $this->user(['user_id' => 2, 'username' => 'bob'])],
            [],
            [['user_id' => 1, 'parent_id' => 3, 'role_name' => 'Administrators']]
        )->getUsers();

        $this->assertSame('3', $rows[0]['current_role_id']);
        $this->assertSame('Administrators', $rows[0]['current_role_name']);
        $this->assertSame('', $rows[1]['current_role_id'], 'a roleless user gets empty strings, not nulls');
        $this->assertSame('', $rows[1]['current_role_name']);
    }

    /**
     * The destructive case. On the create-role form there is no `rid`, so there
     * is no membership to preserve and the old list must be empty. With a `rid`
     * it must not be — see the class docblock.
     */
    public function testTheCreateFormHasNoPriorMembership(): void
    {
        $this->assertSame([], $this->grid([], ['1', '2'], [], 0)->getAssignedUserIds());
        $this->assertFalse($this->grid([], [], [], 0)->hasRole());
    }

    public function testAnExistingRoleReportsItsMembersAsStrings(): void
    {
        $grid = $this->grid([], [1, 2]);

        $this->assertSame(['1', '2'], $grid->getAssignedUserIds());
        $this->assertTrue($grid->hasRole());
    }

    /**
     * A broken role lookup degrades to "nobody is checked" rather than fataling
     * the whole role page. Pinned as it stands; whether it should refuse instead
     * is P2-B3 and the owner's call.
     *
     * The consequence is not the one the docblock here used to claim. This list
     * is emitted into `in_role_user_old`, which `SaveRole` uses to work out whom
     * to REMOVE — so an empty one means nobody is removed, and an administrator
     * who unchecks a user is told the role saved while the user keeps access.
     */
    public function testAFailedRoleLookupYieldsNoMembersRatherThanAnError(): void
    {
        $this->assertSame([], $this->grid([], new \RuntimeException('gone'))->getAssignedUserIds());
    }

    /**
     * And it is no longer silent. The old comment on this test said the swallow
     * "must not be confused with a role that genuinely has no members, which is
     * why the swallow is logged nowhere" — which is backwards: not logging is
     * precisely what made the two indistinguishable.
     */
    public function testAFailedRoleLookupIsRecorded(): void
    {
        $this->grid([], new \RuntimeException('gone'))->getAssignedUserIds();

        $this->assertCount(1, $this->logged);
        $this->assertStringContainsString('role 5', $this->logged[0]);
        $this->assertStringContainsString('will not remove anyone', $this->logged[0]);
    }

    /** A role that genuinely has no members is not reported as a failure. */
    public function testAnEmptyRoleIsNotReportedAsAFailure(): void
    {
        $this->grid([], [])->getAssignedUserIds();

        $this->assertSame([], $this->logged);
    }

    /** An unordered admin list is unusable once there are more than a handful. */
    public function testTheCollectionIsOrderedByUsername(): void
    {
        $this->grid([$this->user(['user_id' => 1, 'username' => 'ada'])])->getUsers();

        $this->assertSame('username asc', $this->collection->orderedBy);
    }

    /**
     * The template calls `getUsers()` per row region; without memoisation each
     * call re-runs the collection and the role query.
     */
    public function testTheUserListIsBuiltOnlyOnce(): void
    {
        $grid = $this->grid([$this->user(['user_id' => 1, 'username' => 'ada'])], ['1']);

        $grid->getUsers();
        $grid->getUsers();

        $this->assertSame(1, $this->collectionsCreated);
    }
}
