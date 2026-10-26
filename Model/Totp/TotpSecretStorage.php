<?php

declare(strict_types=1);

namespace Nebula\Passkey\Model\Totp;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Encryption\EncryptorInterface;

/**
 * Where a TOTP secret lives, and the only place it is ever in clear.
 *
 * A gateway rather than an entity with a repository and a service contract, unlike the passkey
 * credentials in this module. Those are listed, renamed and deleted individually by their owner, so
 * they are entities. This is one row per subject that nothing outside this module reads and that has
 * no identity of its own beyond the account it belongs to. Two hundred lines of AbstractModel
 * boilerplate would buy nothing and would put the secret on an object that Magento serialises into
 * places nobody intends.
 *
 * ONE CLASS, TWO SUBJECTS. The table and the column naming the subject are injected, so the same
 * implementation serves `customer_totp_secret` keyed by `customer_id` and `admin_totp_secret` keyed
 * by `admin_user_id`. Nothing else differs: the encryption, the replay guard and the confirmation
 * rule are properties of TOTP rather than of who is signing in, and the ceremony classes in this
 * module already made the same call for the same reason. Two copies would be two places for the
 * replay guard to drift apart, and the guard is the part that must not.
 *
 * The bindings live in `etc/di.xml`: the concrete type is configured for customers, because that is
 * what every existing call site means by it, and `AdminTotpSecretStorage` is the virtual type for
 * the admin. A caller therefore names which subject it wants and cannot get the other by accident.
 *
 * ENCRYPTED, NOT HASHED. The obvious instinct for a credential is to hash it, and it is wrong here:
 * the server has to reproduce the code to check it, so it needs the secret back. That means no
 * one-way function is available and the best available protection is encryption at rest, using the
 * install's own crypt key. Anyone who can read both the database and `app/etc/env.php` can mint
 * codes; anyone who has only a database dump cannot, and a leaked dump is the common case.
 *
 * The secret is returned as a plain string from exactly one method, and callers are expected to use
 * it and drop it rather than pass it around.
 */
class TotpSecretStorage
{
    /**
     * @param string $table         the secret table for this subject
     * @param string $subjectColumn the column naming the account, `customer_id` or `admin_user_id`
     */
    public function __construct(
        private readonly ResourceConnection $resourceConnection,
        private readonly EncryptorInterface $encryptor,
        private readonly string $table,
        private readonly string $subjectColumn
    ) {
    }

    /**
     * Start an enrolment, replacing any unfinished one.
     *
     * Replacing rather than refusing is deliberate: somebody who abandoned an enrolment and came
     * back should get a fresh secret and a fresh QR code, not an error telling them to finish
     * something they no longer have. Replacing a CONFIRMED secret is prevented by the caller, which
     * is where the decision belongs.
     */
    public function startEnrolment(int $subjectId, string $secret): void
    {
        $connection = $this->resourceConnection->getConnection();

        $connection->insertOnDuplicate(
            $this->resourceConnection->getTableName($this->table),
            [
                $this->subjectColumn => $subjectId,
                'secret' => $this->encryptor->encrypt($secret),
                'confirmed_at' => null,
                'last_used_timestep' => null,
            ],
            ['secret', 'confirmed_at', 'last_used_timestep']
        );
    }

    /**
     * The subject's secret in clear, or null if they have never started an enrolment.
     */
    public function getSecret(int $subjectId): ?string
    {
        $row = $this->findRow($subjectId);

        if ($row === null) {
            return null;
        }

        $secret = $this->encryptor->decrypt((string) $row['secret']);

        // An empty result means the row cannot be decrypted with this install's key, which happens
        // when a database is restored somewhere else. Reporting null makes that look like "no
        // second factor" rather than like a corrupt one, which is the difference between somebody
        // being asked to enrol again and somebody being locked out.
        return $secret !== '' ? $secret : null;
    }

    /**
     * Whether this subject has a second factor that is actually in force.
     *
     * Enrolment is only complete once they have proved they can produce a code. An unconfirmed row
     * is somebody who scanned a QR code and closed the tab, and treating that as active would lock
     * them out of their own account.
     */
    public function isConfirmed(int $subjectId): bool
    {
        $row = $this->findRow($subjectId);

        return $row !== null && $row['confirmed_at'] !== null;
    }

    public function hasEnrolmentInProgress(int $subjectId): bool
    {
        $row = $this->findRow($subjectId);

        return $row !== null && $row['confirmed_at'] === null;
    }

    /**
     * The highest time step already accepted, so a code cannot be spent twice.
     */
    public function getLastUsedTimestep(int $subjectId): ?int
    {
        $row = $this->findRow($subjectId);

        return isset($row['last_used_timestep']) ? (int) $row['last_used_timestep'] : null;
    }

    public function confirm(int $subjectId, int $timestep): void
    {
        $connection = $this->resourceConnection->getConnection();

        $connection->update(
            $this->resourceConnection->getTableName($this->table),
            ['confirmed_at' => date('Y-m-d H:i:s'), 'last_used_timestep' => $timestep],
            [$this->subjectColumn . ' = ?' => $subjectId]
        );
    }

    /**
     * Record that a step has been spent.
     *
     * Guarded on the stored value rather than written unconditionally, so two requests racing with
     * the same code cannot both succeed: whichever updates second matches no row, because the
     * column no longer holds what it was read as. The caller treats zero affected rows as a
     * refusal.
     *
     * @return bool Whether this caller was the one that claimed the step.
     */
    public function claimTimestep(int $subjectId, int $timestep, ?int $expectedPrevious): bool
    {
        $connection = $this->resourceConnection->getConnection();

        $where = [$this->subjectColumn . ' = ?' => $subjectId];
        if ($expectedPrevious === null) {
            $where[] = 'last_used_timestep IS NULL';
        } else {
            $where['last_used_timestep = ?'] = $expectedPrevious;
        }

        $affected = $connection->update(
            $this->resourceConnection->getTableName($this->table),
            ['last_used_timestep' => $timestep],
            $where
        );

        return $affected === 1;
    }

    public function remove(int $subjectId): void
    {
        $connection = $this->resourceConnection->getConnection();

        $connection->delete(
            $this->resourceConnection->getTableName($this->table),
            [$this->subjectColumn . ' = ?' => $subjectId]
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    private function findRow(int $subjectId): ?array
    {
        $connection = $this->resourceConnection->getConnection();

        $select = $connection->select()
            ->from($this->resourceConnection->getTableName($this->table))
            ->where($this->subjectColumn . ' = ?', $subjectId);

        $row = $connection->fetchRow($select);

        return is_array($row) && $row !== [] ? $row : null;
    }
}
