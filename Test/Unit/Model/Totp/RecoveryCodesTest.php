<?php

declare(strict_types=1);

namespace Nebula\Passkey\Test\Unit\Model\Totp;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\Encryption\EncryptorInterface;
use PHPUnit\Framework\TestCase;
use Nebula\Passkey\Model\Totp\RecoveryCodes;

/**
 * The fallback that stops a second factor becoming a way to lose an account.
 *
 * Three properties matter and each is a different kind of mistake.
 *
 * SINGLE USE, and enforced by the write rather than by a read followed by a write, because two
 * requests submitting the same code arrive together far more often than anyone expects when the
 * code is being typed on a phone with a flaky connection.
 *
 * CANONICAL. These are read off paper and typed by hand, with or without the hyphen and in whatever
 * case. Hashing the display form and comparing the typed form is a bug that looks like nothing in
 * review and locks people out in production; the first draft of the class had it.
 *
 * HASHED. Unlike the TOTP secret in this same feature, the server only needs to RECOGNISE these, so
 * a one-way function is available and is strictly better.
 */
class RecoveryCodesTest extends TestCase
{
    private const CUSTOMER = 42;

    /**
     * The binding under test. Overridden by {@see AdminRecoveryCodesTest}, which re-runs every
     * assertion in this file against the admin table. The single-use claim is the property that
     * must not differ between the two subjects, and one implementation is how that is guaranteed.
     */
    protected function table(): string
    {
        return 'customer_totp_recovery_code';
    }

    protected function subjectColumn(): string
    {
        return 'customer_id';
    }

    /**
     * The columns this table actually has. The fake refuses anything else, because MySQL would.
     *
     * @return string[]
     */
    private function columns(): array
    {
        return ['entity_id', $this->subjectColumn(), 'code_hash', 'used_at', 'created_at'];
    }

    private function assertColumnExists(string $column): void
    {
        if (!in_array($column, $this->columns(), true)) {
            throw new \LogicException("no such column in {$this->table()}: {$column}");
        }
    }


    /** Rows the fake database is holding: entity_id => [code_hash, used_at]. */
    private array $rows = [];
    private int $nextId = 1;
    private int $hashComparisons = 0;

    /**
     * Set to make the fake interleave another request between this caller's SELECT and its UPDATE.
     * See testTwoRequestsRacingOnOneCodeOnlyOneWins.
     */
    private bool $raceOnNextUpdate = false;

    /**
     * The control. A batch is issued, and every code in it is usable; without this a class that
     * issued nothing, or issued codes it could not recognise, would satisfy every refusal below.
     */
    public function testEveryIssuedCodeIsAcceptedOnce(): void
    {
        $codes = $this->recoveryCodes()->regenerate(self::CUSTOMER);

        $this->assertCount(RecoveryCodes::BATCH_SIZE, $codes);

        foreach ($codes as $code) {
            $this->assertTrue(
                $this->recoveryCodes()->consume(self::CUSTOMER, $code),
                sprintf('the issued code "%s" was not accepted', $code)
            );
        }
    }

    public function testACodeCannotBeUsedTwice(): void
    {
        $codes = $this->recoveryCodes()->regenerate(self::CUSTOMER);

        $this->assertTrue($this->recoveryCodes()->consume(self::CUSTOMER, $codes[0]));
        $this->assertFalse(
            $this->recoveryCodes()->consume(self::CUSTOMER, $codes[0]),
            'a spent recovery code must not be accepted again'
        );
    }

    /**
     * The hyphen and the case are presentation. All three of these are the same code to the person
     * reading it off a printout, so all three have to work.
     */
    public function testACodeIsAcceptedHoweverItIsTyped(): void
    {
        $codes = $this->recoveryCodes()->regenerate(self::CUSTOMER);
        $display = $codes[0];

        foreach ([$display, str_replace('-', '', $display), strtoupper($display), " $display "] as $typed) {
            $this->resetUsage();
            $this->assertTrue(
                $this->recoveryCodes()->consume(self::CUSTOMER, $typed),
                sprintf('"%s" should be the same code as "%s"', $typed, $display)
            );
        }
    }

    public function testRejectsACodeThatWasNeverIssued(): void
    {
        $this->recoveryCodes()->regenerate(self::CUSTOMER);

        $this->assertFalse($this->recoveryCodes()->consume(self::CUSTOMER, 'aaaaa-bbbbb'));
        $this->assertFalse($this->recoveryCodes()->consume(self::CUSTOMER, ''));
        $this->assertFalse($this->recoveryCodes()->consume(self::CUSTOMER, '   '));
    }

    /**
     * An empty submission is refused BEFORE any hash is compared, and that ordering is the point
     * rather than a detail. The hashes are deliberately expensive, so ten comparisons is a
     * meaningful amount of CPU; letting an empty POST buy that is a lever worth not handing over.
     *
     * Asserted as "validateHash was never reached", because the return value is false either way
     * and a mutation deleting the guard is otherwise invisible.
     */
    public function testAnEmptySubmissionNeverReachesTheExpensiveComparison(): void
    {
        $this->recoveryCodes()->regenerate(self::CUSTOMER);
        $this->hashComparisons = 0;

        $this->assertFalse($this->recoveryCodes()->consume(self::CUSTOMER, '   '));
        $this->assertSame(0, $this->hashComparisons, 'an empty code should not be hashed at all');
    }

    /**
     * Regenerating has to make the old batch worthless. It is what a customer who thinks their
     * printout was seen reaches for, and a regeneration that left the old codes valid would be
     * worse than none, because they would believe they had fixed it.
     */
    public function testRegeneratingInvalidatesTheOldBatch(): void
    {
        $old = $this->recoveryCodes()->regenerate(self::CUSTOMER);
        $new = $this->recoveryCodes()->regenerate(self::CUSTOMER);

        $this->assertNotEquals($old, $new);
        $this->assertFalse(
            $this->recoveryCodes()->consume(self::CUSTOMER, $old[0]),
            'a code from a replaced batch must no longer work'
        );
        $this->assertTrue($this->recoveryCodes()->consume(self::CUSTOMER, $new[0]));
    }

    /**
     * Two requests, one code, genuinely interleaved.
     *
     * Calling consume() twice in a row does NOT test this: the second call's SELECT already excludes
     * the spent row, so it refuses for a reason that has nothing to do with the claim. Three
     * mutations survived a sequential version of this test, including deleting the affected-row
     * check outright.
     *
     * The race is therefore injected at the only moment it can happen: between this caller's SELECT
     * and its UPDATE, the fake marks the row spent, as another request would have. The caller has
     * already decided the code is valid at that point, and the UPDATE is the only thing left that
     * can refuse it. That is the shape of somebody double-tapping submit on a slow connection.
     */
    public function testTwoRequestsRacingOnOneCodeOnlyOneWins(): void
    {
        $codes = $this->recoveryCodes()->regenerate(self::CUSTOMER);

        $this->raceOnNextUpdate = true;

        $this->assertFalse(
            $this->recoveryCodes()->consume(self::CUSTOMER, $codes[0]),
            'a caller that lost the race must be refused, not handed a code somebody else spent'
        );
        $this->assertSame(
            RecoveryCodes::BATCH_SIZE - 1,
            $this->recoveryCodes()->countRemaining(self::CUSTOMER),
            'the code should have been spent exactly once, by the winner'
        );
    }

    /**
     * Spent codes are excluded by the QUERY, not merely refused later.
     *
     * Behaviourally a spent code is refused either way, so this is asserted on the work done: the
     * hashes are deliberately expensive, and comparing against codes that can never match is both
     * waste and a lever. A customer with nothing unused left should cost nothing at all.
     */
    public function testSpentCodesAreNotEvenCompared(): void
    {
        $codes = $this->recoveryCodes()->regenerate(self::CUSTOMER);

        foreach ($codes as $code) {
            $this->recoveryCodes()->consume(self::CUSTOMER, $code);
        }

        $this->hashComparisons = 0;
        $this->assertFalse($this->recoveryCodes()->consume(self::CUSTOMER, $codes[0]));
        $this->assertSame(
            0,
            $this->hashComparisons,
            'codes already spent should not reach the comparison at all'
        );
    }

    public function testCountsOnlyUnusedCodes(): void
    {
        $codes = $this->recoveryCodes()->regenerate(self::CUSTOMER);

        $this->assertSame(RecoveryCodes::BATCH_SIZE, $this->recoveryCodes()->countRemaining(self::CUSTOMER));

        $this->recoveryCodes()->consume(self::CUSTOMER, $codes[0]);
        $this->recoveryCodes()->consume(self::CUSTOMER, $codes[1]);

        $this->assertSame(RecoveryCodes::BATCH_SIZE - 2, $this->recoveryCodes()->countRemaining(self::CUSTOMER));
    }

    /**
     * Codes must not repeat, within a batch or between them. A generator seeded badly enough to
     * repeat would hand two customers the same code without anything else here noticing.
     */
    public function testCodesAreDistinct(): void
    {
        $first = $this->recoveryCodes()->regenerate(self::CUSTOMER);
        $this->rows = [];
        $second = $this->recoveryCodes()->regenerate(self::CUSTOMER);

        $all = array_merge($first, $second);

        $this->assertCount(count($all), array_unique($all));
    }

    /**
     * Never stored in clear. A leaked table of recovery codes is a leaked set of account keys, and
     * unlike a TOTP code these do not expire.
     */
    public function testCodesAreNotStoredInClear(): void
    {
        $codes = $this->recoveryCodes()->regenerate(self::CUSTOMER);

        foreach ($this->rows as $row) {
            foreach ($codes as $code) {
                $this->assertStringNotContainsString(
                    str_replace('-', '', $code),
                    $row['code_hash'],
                    'a recovery code appears in the stored value'
                );
            }
        }
    }

    private function resetUsage(): void
    {
        foreach ($this->rows as $id => $row) {
            $this->rows[$id]['used_at'] = null;
        }
    }

    /**
     * A fake database that HONOURS THE QUERY, rather than one that reimplements the behaviour.
     *
     * The first version stubbed `Select::where()` to return itself and did the filtering in the
     * `fetchAll` callback instead. Five mutations survived against it, all for the same reason: the
     * double was enforcing single use, so deleting `used_at IS NULL` from the production query
     * changed nothing the test could see. A fake that implements the property under test cannot
     * test it.
     *
     * So the conditions are recorded and applied here, and an unrecognised one throws rather than
     * being ignored: a query this fake does not understand must be a test failure, not a silent
     * pass.
     */
    protected function recoveryCodes(): RecoveryCodes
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

        $matching = function () use ($conditions): array {
            $out = [];
            foreach ($this->rows as $id => $row) {
                $keep = true;
                foreach ($conditions as [$cond, $value]) {
                    // The subject predicate is built from the injected column, so this arm has to
                    // be too. The default arm below still throws on anything else, which is what
                    // stops a mutation that drops a condition from passing unnoticed.
                    if ($cond === $this->subjectColumn() . ' = ?') {
                        $keep = $keep && (int) $value === self::CUSTOMER;
                        continue;
                    }
                    $keep = $keep && match ($cond) {
                        'used_at IS NULL' => $row['used_at'] === null,
                        default => throw new \LogicException("fake does not understand: $cond"),
                    };
                }
                if ($keep) {
                    $out[$id] = $row;
                }
            }
            return $out;
        };

        $connection->method('delete')->willReturnCallback(function ($table, array $where) {
            foreach (array_keys($where) as $cond) {
                $this->assertColumnExists(trim(str_replace('= ?', '', (string) $cond)));
            }

            $count = count($this->rows);
            $this->rows = [];
            return $count;
        });

        $connection->method('insertMultiple')->willReturnCallback(function ($table, array $rows) {
            foreach ($rows as $row) {
                // Every column the write names has to exist, because MySQL would refuse otherwise.
                // Without this the subject column was simply dropped on the floor here and a
                // mutation hardcoding the customer column survived with all 11 cases green.
                foreach (array_keys($row) as $column) {
                    $this->assertColumnExists((string) $column);
                }

                $this->rows[$this->nextId++] = ['code_hash' => $row['code_hash'], 'used_at' => null];
            }
            return count($rows);
        });

        $connection->method('fetchAll')->willReturnCallback(static function () use ($matching) {
            $out = [];
            foreach ($matching() as $id => $row) {
                $out[] = ['entity_id' => $id, 'code_hash' => $row['code_hash']];
            }
            return $out;
        });

        $connection->method('fetchOne')->willReturnCallback(static fn () => count($matching()));

        // The conditional claim, honoured as written. A fake that always reported one affected row
        // would let both callers of a raced code win.
        $connection->method('update')->willReturnCallback(function ($table, array $data, array $where) {
            $id = $where['entity_id = ?'] ?? null;
            if ($id === null || !isset($this->rows[$id])) {
                return 0;
            }
            if ($this->raceOnNextUpdate) {
                // Another request got here first, between this caller's SELECT and this UPDATE.
                $this->raceOnNextUpdate = false;
                $this->rows[$id]['used_at'] = '2026-08-06 00:00:00';
            }
            if (in_array('used_at IS NULL', $where, true) && $this->rows[$id]['used_at'] !== null) {
                return 0;
            }
            $this->rows[$id]['used_at'] = $data['used_at'];
            return 1;
        });

        $resource = $this->createStub(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturn($this->table());

        return new RecoveryCodes($resource, $this->encryptor(), $this->table(), $this->subjectColumn());
    }

    /**
     * A real one-way function, not a mock. The property under test is "the stored value recognises
     * the code and reveals nothing", and a stub returning true would assert neither half.
     */
    protected function encryptor(): EncryptorInterface
    {
        $encryptor = $this->createStub(EncryptorInterface::class);
        $encryptor->method('getHash')->willReturnCallback(
            static fn (string $value) => hash('sha256', 'salt:' . $value)
        );
        $encryptor->method('validateHash')->willReturnCallback(
            function (string $value, string $hash) {
                $this->hashComparisons++;
                return hash_equals($hash, hash('sha256', 'salt:' . $value));
            }
        );

        return $encryptor;
    }
}
