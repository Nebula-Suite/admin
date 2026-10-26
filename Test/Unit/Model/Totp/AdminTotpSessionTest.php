<?php

declare(strict_types=1);

namespace Nebula\Passkey\Test\Unit\Model\Totp;

use Magento\Backend\Model\Auth\Session as BackendAuthSession;
use Magento\User\Model\User;
use PHPUnit\Framework\TestCase;
use Nebula\Passkey\Model\Totp\AdminTotpSession;

/**
 * Whether an admin session has passed the second factor.
 *
 * WHY THE DOUBLE IS A SUBCLASS AND NOT A STUB
 *
 * `getUser()`, `setData()` and `unsetData()` are not declared on `Magento\Backend\Model\Auth\Session`
 * at all; they resolve through `SessionManager::__call`, which forwards to the session storage.
 * PHPUnit only overrides methods that exist, so `createStub()` would leave every one of them running
 * the real `__call` against a storage that was never constructed. A subclass that declares them over
 * an in-memory bag is the double that can actually observe what this class writes.
 *
 * The bag is shared between the read and the write on purpose, for the reason the storage classes
 * record: a double that keeps them apart cannot show that they meet.
 */
class AdminTotpSessionTest extends TestCase
{
    private const ADMIN = 7;
    private const SOMEBODY_ELSE = 9;

    /**
     * The control. A fresh session has not passed anything, or every assertion below would be
     * satisfied by a class that always answered false.
     */
    public function testAFreshSessionIsNotVerified(): void
    {
        $session = $this->session(self::ADMIN);

        $this->assertFalse((new AdminTotpSession($session))->isVerified());
    }

    public function testMarkingVerifiedIsRememberedForThatAdministrator(): void
    {
        $session = $this->session(self::ADMIN);
        $totp = new AdminTotpSession($session);

        $totp->markVerified();

        $this->assertTrue($totp->isVerified());
    }

    /**
     * The property the stored id exists for.
     *
     * A session verified as one administrator and then reused by another must not count as verified
     * for the second. Magento regenerates the session id on sign-in, so this should not arise, and
     * that is exactly why it is worth pinning: the guard is invisible until the day something stops
     * regenerating, and a bare boolean would hand the second administrator a satisfied second factor
     * they never passed.
     */
    public function testVerificationDoesNotCarryToADifferentAdministrator(): void
    {
        $session = $this->session(self::ADMIN);
        (new AdminTotpSession($session))->markVerified();

        $session->becomeUser(self::SOMEBODY_ELSE);

        $this->assertFalse((new AdminTotpSession($session))->isVerified());
    }

    /**
     * Nobody signed in is not "verified for administrator 0".
     *
     * This class is asked on requests that have no administrator at all, the sign-in page among
     * them. Reading an id off a null user would make those two states the same value.
     */
    public function testASessionWithNoAdministratorIsNotVerified(): void
    {
        $session = $this->session(null);

        $this->assertFalse((new AdminTotpSession($session))->isVerified());
    }

    /**
     * And marking one writes nothing at all, rather than writing a flag for nobody.
     *
     * THE ORACLE IS THE STORED VALUE, NOT `isVerified()`, and that distinction cost two survivors.
     * The first version of this case marked, then signed an administrator in, then asserted the
     * session did not read as verified. Two mutations passed it: one that wrote the flag with no
     * guard, and one that reported a missing user as administrator zero. Both store `0`, and `0`
     * never equals a real administrator id, so the identity check downstream absorbed them and the
     * assertion could not see either.
     *
     * Asserting that nothing was written observes the mechanism instead of a symptom that something
     * else happens to guarantee. It is also the property actually worth having: a flag stored for
     * nobody is a value in the session waiting for an id comparison to be relaxed.
     */
    public function testMarkingVerifiedWithNoAdministratorStoresNothing(): void
    {
        $session = $this->session(null);

        (new AdminTotpSession($session))->markVerified();

        $this->assertNull(
            $session->getData('nebula_passkey_totp_verified_admin'),
            'A session with no administrator must have nothing written to its verification key.'
        );
    }

    public function testForgettingClearsTheFlag(): void
    {
        $session = $this->session(self::ADMIN);
        $totp = new AdminTotpSession($session);
        $totp->markVerified();

        $totp->forget();

        $this->assertFalse($totp->isVerified());
    }

    /**
     * The storefront's flag is a different key, so the two cannot satisfy each other.
     *
     * They live on separate sessions today and cannot collide. The assertion is about the day
     * somebody merges them, and it costs one line to make that day loud instead of silent.
     */
    public function testTheAdminFlagIsNotTheStorefrontFlag(): void
    {
        $session = $this->session(self::ADMIN);
        (new AdminTotpSession($session))->markVerified();

        $this->assertNull($session->getData('nebula_passkey_totp_verified_customer'));
    }

    private function session(?int $adminUserId): BackendAuthSession
    {
        $session = new class extends BackendAuthSession {
            /** @var array<string, mixed> */
            private array $bag = [];

            private ?User $user = null;

            // Deliberately does not call the parent constructor: none of the framework state it
            // builds is reachable from the four methods this double declares.
            public function __construct()
            {
            }

            public function becomeUser(?int $adminUserId): void
            {
                if ($adminUserId === null) {
                    $this->user = null;
                    return;
                }

                $user = $this->createBareUser();
                $user->setId($adminUserId);
                $this->user = $user;
            }

            public function getUser()
            {
                return $this->user;
            }

            public function getData($key = '', $clear = false)
            {
                return $this->bag[$key] ?? null;
            }

            public function setData($key, $value = null)
            {
                $this->bag[$key] = $value;
                return $this;
            }

            public function unsetData($key = null)
            {
                unset($this->bag[$key]);
                return $this;
            }

            private function createBareUser(): User
            {
                // A real User with no dependencies wired, because only getId()/setId() are touched
                // and those live on DataObject.
                return (new \ReflectionClass(User::class))->newInstanceWithoutConstructor();
            }
        };

        $session->becomeUser($adminUserId);

        return $session;
    }
}
