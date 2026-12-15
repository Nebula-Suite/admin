<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\Customer\Group;

use PHPUnit\Framework\TestCase;
use Nebula\Theme\Model\Customer\Group\LastSavedGroup;

/**
 * The holder whose emptiness is a success signal.
 *
 * Nothing else in the request can say whether the save worked: core's `Group\Save` discards the
 * entity the repository returns and swallows the failure into a redirect. So "was anything
 * remembered" stands in for "did the save succeed", and these tests pin the two ways that could
 * quietly stop being true — a zero or null id being treated as a real one, and a later call
 * clearing an earlier answer.
 */
final class LastSavedGroupTest extends TestCase
{
    public function testItStartsEmpty(): void
    {
        $this->assertNull((new LastSavedGroup())->getId());
    }

    public function testItRemembersARealId(): void
    {
        $holder = new LastSavedGroup();
        $holder->remember(5);

        $this->assertSame(5, $holder->getId());
    }

    /**
     * A group id of 0 is NOT LOGGED IN, which no admin save creates, and a null id is what an
     * unsaved entity returns. Either would send the admin to `customer/group/edit/id/0`.
     */
    public function testItIgnoresNullAndZero(): void
    {
        $holder = new LastSavedGroup();
        $holder->remember(null);
        $holder->remember(0);

        $this->assertNull($holder->getId());
    }

    public function testAnEmptyAnswerDoesNotEraseAGoodOne(): void
    {
        $holder = new LastSavedGroup();
        $holder->remember(9);
        $holder->remember(null);

        $this->assertSame(9, $holder->getId());
    }
}
