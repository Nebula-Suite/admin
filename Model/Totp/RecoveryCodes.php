<?php

declare(strict_types=1);

namespace Nebula\Passkey\Model\Totp;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Encryption\EncryptorInterface;

/**
 * The way back in when the phone is gone.
 *
 * Without these, enabling a second factor is a way to lose an account: phones are lost, wiped and
 * replaced far more often than passwords are forgotten, and a storefront has no help desk that can
 * verify identity out of band. A merchant can reset a customer's second factor from the admin, but
 * that is a support ticket, and most people will simply abandon the account. An administrator has no
 * such backstop at all: nobody above them can reset it from a screen, so for the admin these codes
 * and the CLI reset are the only two ways back in.
 *
 * HASHED, NOT ENCRYPTED, which is the opposite of the TOTP secret in this same feature. The
 * difference is what the server has to do with each. It must REPRODUCE a TOTP code, so it needs the
 * secret back and encryption is the best available. It only has to RECOGNISE a recovery code, so a
 * one-way function is available and is strictly better: a leaked table of hashes is worth nothing.
 *
 * The hash is Magento's own, which is bcrypt/Argon over a random salt, rather than a bare sha256.
 * These are shown once and typed by a human, so they are password-shaped in exactly the way that
 * matters: short enough to be worth brute forcing if the hashing is cheap.
 *
 * ONE CLASS, TWO SUBJECTS, for the reason recorded on {@see TotpSecretStorage}: the table and the
 * column naming the subject are injected and nothing else differs. The single-use claim is the part
 * that must not drift between the two areas, and it cannot if there is only one of it.
 */
class RecoveryCodes
{
    /**
     * Ten, which is what every major implementation issues. Enough that losing a few to a
     * half-remembered printout is survivable, few enough that they stay a fallback.
     */
    public const BATCH_SIZE = 10;

    /**
     * Five bytes, rendered as ten lowercase base32 characters in two groups.
     *
     * 40 bits of entropy per code. That is deliberately weaker than the TOTP secret and deliberately
     * far stronger than a six-digit code, because unlike a TOTP code a recovery code does not expire
     * and so cannot rely on a window to limit guessing. The rate limiter carries the rest.
     */
    private const CODE_BYTES = 5;

    /**
     * @param string $table         the recovery-code table for this subject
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
     * Replace this subject's codes with a fresh batch, and return them in clear.
     *
     * The only time they exist in clear is in this return value, on the way to being shown once.
     * Regenerating discards the previous batch, which is the point: a customer who thinks their
     * codes were seen needs a way to make the old ones worthless.
     *
     * @return string[]
     */
    public function regenerate(int $subjectId): array
    {
        $connection = $this->resourceConnection->getConnection();
        $table = $this->resourceConnection->getTableName($this->table);

        $connection->delete($table, [$this->subjectColumn . ' = ?' => $subjectId]);

        $codes = [];
        $rows = [];
        for ($i = 0; $i < self::BATCH_SIZE; $i++) {
            $code = $this->generateCode();
            $codes[] = $code;
            $rows[] = [
                $this->subjectColumn => $subjectId,
                'code_hash' => $this->encryptor->getHash($this->canonical($code), true),
                'used_at' => null,
            ];
        }

        $connection->insertMultiple($table, $rows);

        return $codes;
    }

    /**
     * Spend a recovery code, if it is one of this subject's and has not been used.
     *
     * Every unused code is compared, because the hashes are salted per row and there is nothing to
     * look up by. That is a linear scan over at most ten rows.
     *
     * The update is the claim rather than a separate write: two requests submitting the same code
     * at once both find the row, and only the one whose UPDATE matches `used_at IS NULL` affects it.
     * The other is told the code is spent, which it now is.
     */
    public function consume(int $subjectId, string $code): bool
    {
        $code = $this->canonical($code);
        if ($code === '') {
            return false;
        }

        $connection = $this->resourceConnection->getConnection();
        $table = $this->resourceConnection->getTableName($this->table);

        $select = $connection->select()
            ->from($table, ['entity_id', 'code_hash'])
            ->where($this->subjectColumn . ' = ?', $subjectId)
            ->where('used_at IS NULL');

        foreach ($connection->fetchAll($select) as $row) {
            if (!$this->encryptor->validateHash($code, (string) $row['code_hash'])) {
                continue;
            }

            $affected = $connection->update(
                $table,
                ['used_at' => date('Y-m-d H:i:s')],
                ['entity_id = ?' => (int) $row['entity_id'], 'used_at IS NULL']
            );

            return $affected === 1;
        }

        return false;
    }

    /**
     * How many are left, so the holder can be told before they run out.
     */
    public function countRemaining(int $subjectId): int
    {
        $connection = $this->resourceConnection->getConnection();

        $select = $connection->select()
            ->from($this->resourceConnection->getTableName($this->table), ['count' => 'COUNT(*)'])
            ->where($this->subjectColumn . ' = ?', $subjectId)
            ->where('used_at IS NULL');

        return (int) $connection->fetchOne($select);
    }

    public function removeAll(int $subjectId): void
    {
        $connection = $this->resourceConnection->getConnection();

        $connection->delete(
            $this->resourceConnection->getTableName($this->table),
            [$this->subjectColumn . ' = ?' => $subjectId]
        );
    }

    /**
     * What a submitted code is reduced to before it is hashed or compared.
     *
     * The hyphen and the case are presentation. A customer reading a code off a printout types it
     * with the hyphen, without it, or in capitals, and all three are the same code. Both the write
     * and the read go through here, so a code stored one way cannot fail to match itself typed
     * another: hashing the display form and comparing the typed form is exactly the bug this
     * prevents, and the first draft of this class had it.
     */
    private function canonical(string $code): string
    {
        return strtolower((string) preg_replace('/[^A-Za-z0-9]/', '', $code));
    }

    /**
     * Lowercase base32, hyphenated in the middle for readability.
     *
     * The alphabet excludes `0`, `1`, `8`, `9` and the letters people confuse with them, because
     * these are read off paper and typed by hand.
     */
    private function generateCode(): string
    {
        $alphabet = 'abcdefghijklmnopqrstuvwxyz234567';
        $bytes = random_bytes(self::CODE_BYTES * 2);

        $code = '';
        for ($i = 0; $i < 10; $i++) {
            $code .= $alphabet[ord($bytes[$i]) % 32];
        }

        return substr($code, 0, 5) . '-' . substr($code, 5);
    }
}
