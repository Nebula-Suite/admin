<?php

declare(strict_types=1);

namespace Nebula\Passkey\Test\Unit\Model\Authentication;

use PHPUnit\Framework\TestCase;
use Nebula\Passkey\Model\Authentication\AdminAuthResult;

/**
 * The result a verifier hands back, and specifically which way its optional argument fails.
 *
 * `wasUserVerified()` decides whether a passkey sign-in may waive the install's second factor, and
 * the constructor argument that sets it is optional. A default of true would mean any caller that
 * forgot to pass it silently waived two-factor auth for every sign-in, which is a security
 * regression written as an omission rather than as a change.
 *
 * A mutation run is what put this file here: flipping the default to true failed nothing, because
 * every existing test constructed the object with the argument present.
 */
class AdminAuthResultTest extends TestCase
{
    public function testUserVerificationDefaultsToTheAnswerThatWaivesNothing(): void
    {
        $result = new AdminAuthResult(adminUserId: 7, username: 'someone');

        $this->assertFalse(
            $result->wasUserVerified(),
            'A caller that omits the flag must not have two-factor auth waived on its behalf.'
        );
    }

    /**
     * The control. Without it a `wasUserVerified()` hard-wired to false would satisfy the test
     * above while making the whole two-factor integration dead code.
     */
    public function testUserVerificationIsReportedWhenItHappened(): void
    {
        $result = new AdminAuthResult(adminUserId: 7, username: 'someone', userVerified: true);

        $this->assertTrue($result->wasUserVerified());
    }

    public function testCarriesTheIdentityItWasGiven(): void
    {
        $result = new AdminAuthResult(adminUserId: 7, username: 'someone');

        $this->assertSame(7, $result->getAdminUserId());
        $this->assertSame('someone', $result->getUsername());
    }
}
