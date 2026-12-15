<?php

declare(strict_types=1);

namespace Nebula\Component\Test\Unit\Model\Diagnostics;

use Magento\Backend\Model\Auth\Session;
use Magento\Framework\App\State;
use Magento\Framework\DataObject;
use Nebula\Component\Model\Diagnostics\InertNoticePreference;
use PHPUnit\Framework\TestCase;

/**
 * The per-administrator gate on the inert-call pill (#325).
 *
 * Every case names both directions. A gate asserted only in the "hidden"
 * direction passes just as well when it is wired to false, which is the shape
 * that ships a diagnostic nobody can turn back on.
 */
class InertNoticePreferenceTest extends TestCase
{
    /** Captures what was written back, so the whole blob can be asserted. */
    private ?DataObject $user = null;

    /**
     * Same doubles as PinnedItemsTest, for the same reason: core declares
     * getUser() only as an @method tag, so it cannot be mocked, and extra is a
     * read-modify-write on a blob shared with other features.
     *
     * @param array<string, mixed>|null|false $extra false = no signed-in user
     */
    private function preference(array|null|false $extra, string $mode): InertNoticePreference
    {
        $this->user = $extra === false ? null : new class ($extra) extends DataObject {
            /** @param array<string, mixed>|null $extra */
            public function __construct(private array|null $extra)
            {
                parent::__construct();
            }

            public function getExtra(): array|null
            {
                return $this->extra;
            }

            /** @param array<string, mixed> $extra */
            public function saveExtra(array $extra): void
            {
                $this->extra = $extra;
            }
        };

        $user = $this->user;
        $session = new class ($user) extends Session {
            public function __construct(private ?DataObject $user)
            {
            }

            public function getUser(): ?DataObject
            {
                return $this->user;
            }
        };

        $state = $this->createStub(State::class);
        $state->method('getMode')->willReturn($mode);

        return new InertNoticePreference($session, $state);
    }

    /** @return array<string, mixed> */
    private function savedExtra(): array
    {
        return (array) $this->user?->getExtra();
    }

    public function testNoStoredChoiceFollowsDeveloperMode(): void
    {
        self::assertTrue(
            $this->preference([], State::MODE_DEVELOPER)->isPillVisible(),
            'A developer who never answered must keep the diagnostic they had before #325'
        );
        self::assertFalse(
            $this->preference([], State::MODE_PRODUCTION)->isPillVisible(),
            'A merchant who never answered must not start seeing plumbing'
        );
    }

    public function testAnExplicitChoiceWinsOverDeveloperMode(): void
    {
        self::assertFalse(
            $this->preference(['nebulaInertNotice' => false], State::MODE_DEVELOPER)->isPillVisible(),
            'Off must silence the pill on a developer install'
        );
        self::assertTrue(
            $this->preference(['nebulaInertNotice' => true], State::MODE_PRODUCTION)->isPillVisible(),
            'On must show the pill to an admin debugging a production install'
        );
    }

    public function testStoredReportsTheChoiceItselfRatherThanTheOutcome(): void
    {
        self::assertNull($this->preference([], State::MODE_DEVELOPER)->stored());
        self::assertNull(
            $this->preference(['nebulaInertNotice' => null], State::MODE_DEVELOPER)->stored(),
            'A cleared choice must read as "never answered", not as false'
        );
        self::assertTrue($this->preference(['nebulaInertNotice' => true], State::MODE_PRODUCTION)->stored());
        self::assertFalse($this->preference(['nebulaInertNotice' => false], State::MODE_DEVELOPER)->stored());
    }

    public function testAnUnrelatedExtraPayloadIsNotAChoice(): void
    {
        // admin_user.extra is shared with menu pinning and config pinning, so the
        // absence of this one key has to mean "never answered" rather than "off".
        $preference = $this->preference(['nebulaPinnedMenuItems' => ['a', 'b']], State::MODE_DEVELOPER);

        self::assertNull($preference->stored());
        self::assertTrue($preference->isPillVisible());
    }

    public function testWithoutASessionNothingIsStoredAndDeveloperModeDecides(): void
    {
        $noUser = $this->preference(false, State::MODE_DEVELOPER);
        self::assertNull($noUser->stored());
        self::assertTrue($noUser->isPillVisible());

        // Saving must be a no-op rather than a fatal: a preference write can never
        // be the reason a request fails.
        $noUser->save(true);
        self::assertNull($noUser->stored());
    }

    public function testSaveWritesThroughTheSharedExtraBlobWithoutDroppingOtherKeys(): void
    {
        $preference = $this->preference(['nebulaPinnedMenuItems' => ['dashboard']], State::MODE_DEVELOPER);

        $preference->save(false);

        self::assertSame(
            ['nebulaPinnedMenuItems' => ['dashboard'], 'nebulaInertNotice' => false],
            $this->savedExtra(),
            'A preference write must not drop a sibling feature\'s state from the shared blob'
        );
        self::assertFalse($preference->stored());
    }

    public function testClearingTheChoiceReturnsTheAdministratorToDeveloperMode(): void
    {
        $preference = $this->preference(['nebulaInertNotice' => false], State::MODE_DEVELOPER);
        self::assertFalse($preference->isPillVisible());

        $preference->save(null);

        self::assertNull($preference->stored());
        self::assertTrue($preference->isPillVisible());
    }
}
