<?php

declare(strict_types=1);

namespace Nebula\Passkey\Test\Unit\Model\Totp;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\Encryption\EncryptorInterface;
use PHPUnit\Framework\TestCase;
use Nebula\Passkey\Model\Totp\TotpSecretStorage;

/**
 * Where the second factor's secret lives.
 *
 * Four properties, and three of them are the difference between a working feature and a lockout.
 *
 * ENCRYPTED AT REST, because the server has to reproduce a code to check it and therefore cannot
 * hash. A database dump must not be a set of working second factors.
 *
 * UNCONFIRMED IS NOT ACTIVE. Someone who scanned a QR code and closed the tab has a row but no
 * working authenticator. Treating that as an active second factor locks them out of their own
 * account with no way back.
 *
 * A TIME STEP IS CLAIMED, not merely recorded. Two requests carrying the same code arrive together
 * more often than expected when the code is typed on a phone, and the claim is what makes the
 * second one lose.
 *
 * AN UNREADABLE SECRET IS NOT A SECRET. A row restored onto an install with a different crypt key
 * cannot be decrypted, and reporting that as "no second factor" is the difference between asking
 * the customer to enrol again and locking them out permanently.
 */
class TotpSecretStorageTest extends TestCase
{
    private const CUSTOMER = 42;

    /**
     * The binding under test. Overridden by {@see AdminTotpSecretStorageTest}, which re-runs every
     * assertion in this file against the admin table, because the two subjects share one
     * implementation and the replay guard is the part that must not differ between them.
     */
    protected function table(): string
    {
        return 'customer_totp_secret';
    }

    protected function subjectColumn(): string
    {
        return 'customer_id';
    }

    private const SECRET = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';

    /** @var array<string, mixed>|null */
    private ?array $row = null;
    private bool $raceOnNextUpdate = false;
    private bool $decryptFails = false;

    /**
     * The control. A secret written can be read back; without it, storage that stored nothing would
     * satisfy every refusal below.
     */
    public function testAStoredSecretComesBackOut(): void
    {
        $storage = $this->storage();
        $storage->startEnrolment(self::CUSTOMER, self::SECRET);

        $this->assertSame(self::SECRET, $storage->getSecret(self::CUSTOMER));
    }

    public function testACustomerWithNoEnrolmentHasNoSecret(): void
    {
        $this->assertNull($this->storage()->getSecret(self::CUSTOMER));
        $this->assertFalse($this->storage()->isConfirmed(self::CUSTOMER));
    }

    /**
     * The stored column must not contain the secret. This is the whole reason the encryptor is
     * there, and a mutation that dropped the call would otherwise be invisible: the round trip
     * above passes either way.
     */
    public function testTheSecretIsNotStoredInClear(): void
    {
        $this->storage()->startEnrolment(self::CUSTOMER, self::SECRET);

        $this->assertNotNull($this->row);
        $this->assertStringNotContainsString(
            self::SECRET,
            (string) $this->row['secret'],
            'the TOTP secret is readable in the stored value'
        );
    }

    /**
     * An enrolment that was started is not a second factor yet.
     */
    public function testAnUnconfirmedEnrolmentIsNotActive(): void
    {
        $storage = $this->storage();
        $storage->startEnrolment(self::CUSTOMER, self::SECRET);

        $this->assertFalse($storage->isConfirmed(self::CUSTOMER));
        $this->assertTrue($storage->hasEnrolmentInProgress(self::CUSTOMER));
    }

    public function testConfirmingMakesItActiveAndSpendsTheStepUsedToConfirm(): void
    {
        $storage = $this->storage();
        $storage->startEnrolment(self::CUSTOMER, self::SECRET);
        $storage->confirm(self::CUSTOMER, 12345);

        $this->assertTrue($storage->isConfirmed(self::CUSTOMER));
        $this->assertFalse($storage->hasEnrolmentInProgress(self::CUSTOMER));
        $this->assertSame(
            12345,
            $storage->getLastUsedTimestep(self::CUSTOMER),
            'the code used to confirm must be spent, or it works a second time'
        );
    }

    /**
     * Restarting must produce a genuinely fresh enrolment, not resurrect the old state. A customer
     * who abandoned an enrolment and came back should get a new secret and an unspent counter.
     */
    public function testRestartingAnEnrolmentClearsTheOldState(): void
    {
        $storage = $this->storage();
        $storage->startEnrolment(self::CUSTOMER, self::SECRET);
        $storage->confirm(self::CUSTOMER, 12345);

        $storage->startEnrolment(self::CUSTOMER, 'KRSXG5CTMVRXEZLUKRSXG5CTMVRXEZLU');

        $this->assertSame('KRSXG5CTMVRXEZLUKRSXG5CTMVRXEZLU', $storage->getSecret(self::CUSTOMER));
        $this->assertFalse($storage->isConfirmed(self::CUSTOMER));
        $this->assertNull($storage->getLastUsedTimestep(self::CUSTOMER));
    }

    public function testClaimingATimeStepSucceedsOnce(): void
    {
        $storage = $this->storage();
        $storage->startEnrolment(self::CUSTOMER, self::SECRET);
        $storage->confirm(self::CUSTOMER, 100);

        $this->assertTrue($storage->claimTimestep(self::CUSTOMER, 101, 100));
        $this->assertSame(101, $storage->getLastUsedTimestep(self::CUSTOMER));
    }

    /**
     * The claim is conditional on what was read, so a caller working from a stale value loses.
     * Without that, two requests carrying the same code both succeed and the code is spent twice.
     */
    public function testAClaimBasedOnAStaleValueIsRefused(): void
    {
        $storage = $this->storage();
        $storage->startEnrolment(self::CUSTOMER, self::SECRET);
        $storage->confirm(self::CUSTOMER, 100);
        $storage->claimTimestep(self::CUSTOMER, 101, 100);

        $this->assertFalse(
            $storage->claimTimestep(self::CUSTOMER, 101, 100),
            'a claim against a value that has since moved on must not succeed'
        );
    }

    /**
     * The same race as the recovery codes, injected the same way: another request lands between
     * this caller reading the counter and writing it.
     */
    public function testTwoRequestsRacingOnOneStepOnlyOneWins(): void
    {
        $storage = $this->storage();
        $storage->startEnrolment(self::CUSTOMER, self::SECRET);

        $this->raceOnNextUpdate = true;

        $this->assertFalse(
            $storage->claimTimestep(self::CUSTOMER, 101, null),
            'the caller that lost the race must be refused'
        );
    }

    /**
     * The first claim of all is guarded on the column being null, which is a different SQL shape
     * from the ones after it. Getting that wrong means the very first sign-in after enrolment is
     * either always refused or never guarded.
     */
    public function testTheFirstClaimIsGuardedOnThereBeingNoPreviousStep(): void
    {
        $storage = $this->storage();
        $storage->startEnrolment(self::CUSTOMER, self::SECRET);

        $this->assertTrue($storage->claimTimestep(self::CUSTOMER, 101, null));
        $this->assertFalse(
            $storage->claimTimestep(self::CUSTOMER, 102, null),
            'once a step exists, a claim expecting none must lose'
        );
    }

    /**
     * A row that cannot be decrypted reads as absent, not as a broken second factor. This is what a
     * database restored onto an install with a different crypt key looks like, and the alternative
     * is a customer permanently unable to sign in.
     */
    public function testASecretThatCannotBeDecryptedReadsAsAbsent(): void
    {
        $storage = $this->storage();
        $storage->startEnrolment(self::CUSTOMER, self::SECRET);

        $this->decryptFails = true;

        $this->assertNull($storage->getSecret(self::CUSTOMER));
    }

    public function testRemovingDropsTheEnrolment(): void
    {
        $storage = $this->storage();
        $storage->startEnrolment(self::CUSTOMER, self::SECRET);
        $storage->remove(self::CUSTOMER);

        $this->assertNull($storage->getSecret(self::CUSTOMER));
        $this->assertFalse($storage->isConfirmed(self::CUSTOMER));
    }

    /**
     * The columns this table actually has.
     *
     * The fake refuses anything else, because MySQL would. That is what makes the injected subject
     * column testable at all: addressing `customer_id` against `admin_totp_secret` is not a query
     * that quietly matches nothing, it is `Unknown column`, and a fake that shrugged at it let three
     * mutations survive with every assertion in this file still green.
     *
     * @return string[]
     */
    private function columns(): array
    {
        return [
            'entity_id',
            $this->subjectColumn(),
            'secret',
            'confirmed_at',
            'last_used_timestep',
            'created_at',
        ];
    }

    private function assertColumnExists(string $column): void
    {
        if (!in_array($column, $this->columns(), true)) {
            throw new \LogicException("no such column in {$this->table()}: {$column}");
        }
    }

    /**
     * A fake that honours the query, for the reason recorded on RecoveryCodesTest: a double which
     * reimplements the property under test cannot test it.
     */
    protected function storage(): TotpSecretStorage
    {
        $connection = $this->createStub(AdapterInterface::class);
        $conditions = new \ArrayObject();

        $connection->method('select')->willReturnCallback(function () use ($conditions) {
            $conditions->exchangeArray([]);
            $select = $this->createStub(Select::class);
            $select->method('from')->willReturnSelf();
            $select->method('where')->willReturnCallback(
                static function (string $cond, $value = null) use ($select, $conditions) {
                    $conditions->append([$cond, $value]);
                    return $select;
                }
            );
            return $select;
        });

        // The read path honours its WHERE. Previously it returned the stored row whatever was
        // asked, so every read-side mutation survived: the column the code selected on was never
        // observed by anything.
        $connection->method('fetchRow')->willReturnCallback(function () use ($conditions) {
            if ($this->row === null) {
                return false;
            }

            foreach ($conditions as [$cond, $value]) {
                $column = trim(str_replace('= ?', '', $cond));
                $this->assertColumnExists($column);
                if ((int) $value !== (int) $this->row[$column]) {
                    return false;
                }
            }

            return $this->row;
        });

        // Modelled properly, because the columns list is the behaviour under test in
        // testRestartingAnEnrolmentClearsTheOldState: on a duplicate key MySQL updates ONLY the
        // named columns and leaves the rest as they were. A fake that replaced the whole row
        // wholesale let a mutation narrowing that list survive.
        $connection->method('insertOnDuplicate')->willReturnCallback(
            function ($table, array $data, array $updateColumns = []) {
                foreach (array_keys($data) as $column) {
                    $this->assertColumnExists((string) $column);
                }

                if ($this->row === null) {
                    $this->row = $data;
                    return 1;
                }

                foreach ($updateColumns as $column) {
                    $this->row[$column] = $data[$column] ?? null;
                }
                return 2;
            }
        );

        $connection->method('delete')->willReturnCallback(function ($table, array $where) {
            foreach (array_keys($where) as $cond) {
                $this->assertColumnExists(trim(str_replace('= ?', '', (string) $cond)));
            }

            $existed = $this->row !== null;
            $this->row = null;
            return $existed ? 1 : 0;
        });

        $connection->method('update')->willReturnCallback(function ($table, array $data, array $where) {
            if ($this->row === null) {
                return 0;
            }

            // The subject predicate, honoured rather than ignored. Without this a mutation that
            // addressed the wrong column would still update the row and every assertion here
            // would pass, which is what "the fake reimplements the property under test" means.
            $subject = $where[$this->subjectColumn() . ' = ?'] ?? null;
            if ($subject === null || (int) $subject !== self::CUSTOMER) {
                return 0;
            }

            if ($this->raceOnNextUpdate) {
                $this->raceOnNextUpdate = false;
                $this->row['last_used_timestep'] = 999;
            }

            // Honour the guard as written, which is the whole point of the claim.
            if (
                in_array('last_used_timestep IS NULL', $where, true)
                && $this->row['last_used_timestep'] !== null
            ) {
                return 0;
            }
            if (
                array_key_exists('last_used_timestep = ?', $where)
                && (int) $this->row['last_used_timestep'] !== (int) $where['last_used_timestep = ?']
            ) {
                return 0;
            }

            $this->row = array_merge($this->row, $data);
            return 1;
        });

        $resource = $this->createStub(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturn($this->table());

        return new TotpSecretStorage($resource, $this->encryptor(), $this->table(), $this->subjectColumn());
    }

    /**
     * A real transformation rather than an identity stub, so "not stored in clear" means something.
     */
    protected function encryptor(): EncryptorInterface
    {
        $encryptor = $this->createStub(EncryptorInterface::class);
        $encryptor->method('encrypt')->willReturnCallback(
            static fn (string $value) => 'enc:' . base64_encode(strrev($value))
        );
        $encryptor->method('decrypt')->willReturnCallback(
            function (string $value) {
                if ($this->decryptFails || !str_starts_with($value, 'enc:')) {
                    return '';
                }
                return strrev((string) base64_decode(substr($value, 4)));
            }
        );

        return $encryptor;
    }
}
