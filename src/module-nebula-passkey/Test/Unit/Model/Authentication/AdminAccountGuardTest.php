<?php

declare(strict_types=1);

namespace Nebula\Passkey\Test\Unit\Model\Authentication;

use Magento\Framework\Exception\AuthenticationException;
use Magento\User\Model\User;
use PHPUnit\Framework\TestCase;
use Nebula\Passkey\Model\Authentication\AdminAccountGuard;

/**
 * The guard that makes deactivating an administrator revoke their passkey.
 *
 * Until 2026-08-06 it did not. `Verify` called `setUser()` and `processLogin()` as soon as the
 * WebAuthn assertion checked out, which skips everything `User::verifyIdentity()` does after the
 * password hash: the `is_active` test and the assigned-role test. So the two things an operator
 * does to cut off an account both left passkey login working, and nothing anywhere reported it,
 * because to Magento a valid session had simply appeared.
 *
 * The oracle is the guard's own decision, not a rendered login. A test that drove the controller
 * would observe the symptom and would still pass if the guard were called with the wrong user.
 */
class AdminAccountGuardTest extends TestCase
{
    /**
     * The control. Without it, a guard that threw unconditionally would satisfy every other test
     * in this class while locking every administrator out of the admin.
     */
    public function testAdmitsAnActiveUserWithARole(): void
    {
        $guard = new AdminAccountGuard();

        $guard->assertMayAuthenticate($this->user(id: 7, isActive: '1', hasRole: true));

        $this->addToAssertionCount(1);
    }

    public function testRefusesADeactivatedUser(): void
    {
        $guard = new AdminAccountGuard();

        $this->expectException(AuthenticationException::class);
        $guard->assertMayAuthenticate($this->user(id: 7, isActive: '0', hasRole: true));
    }

    /**
     * `is_active` comes back from the database as a string, and a mutation that rewrote the test
     * to `!== 1` passed every other case here because `(string) 0 !== '1'` and `(string) 1 !== '1'`
     * are both what the wrong comparison wants. This pins the value the column actually holds.
     */
    public function testRefusesADeactivatedUserWhenTheFlagIsAnInteger(): void
    {
        $guard = new AdminAccountGuard();

        $this->expectException(AuthenticationException::class);
        $guard->assertMayAuthenticate($this->user(id: 7, isActive: 0, hasRole: true));
    }

    /**
     * Magento refuses a password login for a user whose role was removed, so passkey login has to
     * as well. Removing someone's role is the other way an operator revokes admin access, and it
     * leaves `is_active` alone.
     */
    public function testRefusesAUserWithNoAssignedRole(): void
    {
        $guard = new AdminAccountGuard();

        $this->expectException(AuthenticationException::class);
        $guard->assertMayAuthenticate($this->user(id: 7, isActive: '1', hasRole: false));
    }

    /**
     * An unsaved User object answers '1' to getIsActive() and true to a stubbed hasAssigned2Role(),
     * so without an explicit id test the guard would admit a user that was never loaded. That is
     * the shape a repository miss takes.
     */
    public function testRefusesAUserThatWasNeverLoaded(): void
    {
        $guard = new AdminAccountGuard();

        $this->expectException(AuthenticationException::class);
        $guard->assertMayAuthenticate($this->user(id: null, isActive: '1', hasRole: true));
    }

    /**
     * The disabled-account message must match the one Magento gives a password login, or the
     * difference between the two is an oracle telling an attacker which accounts exist and are
     * merely disabled. Asserted as a string rather than trusting the two call sites to stay in
     * step by inspection.
     */
    public function testGivesADeactivatedUserTheSameAnswerMagentoGives(): void
    {
        $guard = new AdminAccountGuard();

        try {
            $guard->assertMayAuthenticate($this->user(id: 7, isActive: '0', hasRole: true));
            $this->fail('Expected the guard to refuse a deactivated user.');
        } catch (AuthenticationException $e) {
            $this->assertSame(
                'The account sign-in was incorrect or your account is disabled temporarily. '
                . 'Please wait and try again later.',
                $e->getMessage()
            );
        }
    }

    private function user(?int $id, string|int $isActive, bool $hasRole): User
    {
        $user = $this->createStub(User::class);

        $user->method('getId')->willReturn($id);
        $user->method('getIsActive')->willReturn($isActive);
        $user->method('hasAssigned2Role')->willReturn($hasRole);

        return $user;
    }
}
