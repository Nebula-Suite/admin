<?php

declare(strict_types=1);

namespace Nebula\Passkey\Test\Unit\Model;

use PHPUnit\Framework\TestCase;
use Nebula\Passkey\Model\UserHandle;

/**
 * The opaque identifier written into an authenticator.
 *
 * Two properties, pulling in opposite directions, and both load bearing.
 *
 * STABLE, because the handle is stored on the authenticator, sometimes for years and sometimes on
 * hardware the merchant does not control. A handle that changes orphans every credential already
 * enrolled against it, and the failure looks like "my passkey stopped working" with nothing in any
 * log.
 *
 * OPAQUE, because a handle that was the primary key would tell anyone who read a security key how
 * many administrators an install has and let them address a specific one.
 *
 * And SEPARATE PER AREA, because admin 3 and customer 3 are different subjects. The handle is one
 * of the values an assertion is checked against, so a collision between them would be a hole
 * between the storefront and the admin.
 */
class UserHandleTest extends TestCase
{
    /**
     * The control, and the property everything else depends on: the same subject always gets the
     * same handle. Without it a passing opacity test would be satisfied by random_bytes().
     */
    public function testTheSameSubjectAlwaysGetsTheSameHandle(): void
    {
        $handle = new UserHandle();

        $this->assertSame($handle->forAdmin(7), $handle->forAdmin(7));
        $this->assertSame($handle->forCustomer(7), $handle->forCustomer(7));
    }

    public function testDifferentSubjectsGetDifferentHandles(): void
    {
        $handle = new UserHandle();

        $this->assertNotSame($handle->forAdmin(7), $handle->forAdmin(8));
    }

    /**
     * The one that matters most. Admin 7 and customer 7 share an integer and nothing else; a shared
     * handle would let a credential enrolled on the storefront answer for an administrator.
     */
    public function testAnAdminAndACustomerWithTheSameIdDoNotCollide(): void
    {
        $handle = new UserHandle();

        $this->assertNotSame(
            $handle->forAdmin(7),
            $handle->forCustomer(7),
            'An admin and a customer sharing an id must not share a WebAuthn user handle.'
        );
    }

    /**
     * Opacity, asserted as "the id does not appear in the output". A hash satisfies this; so would
     * several other things, which is the point: the assertion is about the property, not about
     * sha256 specifically.
     */
    public function testTheHandleDoesNotContainTheIdentifier(): void
    {
        $handle = new UserHandle();

        $this->assertStringNotContainsString('123456', $handle->forAdmin(123456));
        $this->assertStringNotContainsString('123456', $handle->forCustomer(123456));
    }

    /**
     * WebAuthn caps `user.id` at 64 bytes. A handle longer than that is rejected by the
     * authenticator, and the failure surfaces as a browser error with no server-side trace.
     */
    public function testTheHandleFitsInsideTheWebauthnLimit(): void
    {
        $handle = new UserHandle();

        $this->assertLessThanOrEqual(64, strlen($handle->forAdmin(1)));
        $this->assertLessThanOrEqual(64, strlen($handle->forCustomer(PHP_INT_MAX)));
    }
}
