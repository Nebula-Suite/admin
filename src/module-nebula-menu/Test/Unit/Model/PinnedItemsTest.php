<?php

declare(strict_types=1);

namespace Nebula\Menu\Test\Unit\Model;

use Magento\Backend\Model\Auth\Session;
use Magento\Framework\DataObject;
use PHPUnit\Framework\TestCase;
use Nebula\Menu\Model\PinnedItems;

/**
 * Pinned menu items, stored per admin user in the user's `extra` blob.
 *
 * `extra` is shared: the grid bookmarks, the last-visited page and anything
 * else core or a third party keeps there live in the same array. So the
 * property that matters most is not that pinning works, it is that pinning
 * does not take anything else with it — a read-modify-write that dropped a
 * sibling key would silently wipe another feature's state, and nothing would
 * point at the menu.
 */
class PinnedItemsTest extends TestCase
{
    /** Captures what was written back, so the whole blob can be asserted. */
    private ?DataObject $user = null;

    /** @param array<string, mixed>|null|false $extra false → no session user */
    private function pinnedItems(array|null|false $extra): PinnedItems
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

        return new PinnedItems($session);
    }

    /** @return array<string, mixed> */
    private function savedExtra(): array
    {
        return (array) $this->user?->getExtra();
    }

    public function testPinnedIdsComeBackInOrder(): void
    {
        $items = $this->pinnedItems(['nebulaPinnedMenuItems' => ['a', 'b', 'c']]);

        $this->assertSame(['a', 'b', 'c'], $items->getPinnedIds());
    }

    public function testAUserWhoHasNeverPinnedAnythingHasNothingPinned(): void
    {
        $this->assertSame([], $this->pinnedItems([])->getPinnedIds());
        $this->assertSame([], $this->pinnedItems(null)->getPinnedIds());
    }

    public function testIsPinnedAnswersForBothCases(): void
    {
        $items = $this->pinnedItems(['nebulaPinnedMenuItems' => ['Magento_Catalog::catalog']]);

        $this->assertTrue($items->isPinned('Magento_Catalog::catalog'));
        $this->assertFalse($items->isPinned('Magento_Sales::sales'));
    }

    public function testTogglingAnUnpinnedItemPinsIt(): void
    {
        $items = $this->pinnedItems(['nebulaPinnedMenuItems' => ['a']]);

        $this->assertTrue($items->toggle('b'));
        $this->assertSame(['a', 'b'], $this->savedExtra()['nebulaPinnedMenuItems']);
    }

    public function testTogglingAPinnedItemUnpinsIt(): void
    {
        $items = $this->pinnedItems(['nebulaPinnedMenuItems' => ['a', 'b', 'c']]);

        $this->assertFalse($items->toggle('b'));
        $this->assertSame(['a', 'c'], $this->savedExtra()['nebulaPinnedMenuItems']);
    }

    /**
     * `array_diff` preserves keys, so unpinning from the middle would leave a
     * gap and the list would serialise to a JSON object rather than an array —
     * the menu then reads no pins at all.
     */
    public function testUnpinningFromTheMiddleLeavesAListNotAGappedArray(): void
    {
        $items = $this->pinnedItems(['nebulaPinnedMenuItems' => ['a', 'b', 'c']]);
        $items->toggle('b');

        $this->assertSame([0, 1], array_keys($this->savedExtra()['nebulaPinnedMenuItems']));
    }

    /**
     * The one that would be expensive to find later: `extra` is shared with
     * grid bookmarks and everything else that keeps per-user state there.
     */
    public function testPinningPreservesEveryOtherKeyInTheSharedExtraBlob(): void
    {
        $items = $this->pinnedItems([
            'configState' => ['section' => 1],
            'gridBookmarks' => ['product_listing' => 'current'],
        ]);

        $items->toggle('Magento_Catalog::catalog');
        $extra = $this->savedExtra();

        $this->assertSame(['section' => 1], $extra['configState']);
        $this->assertSame(['product_listing' => 'current'], $extra['gridBookmarks']);
        $this->assertSame(['Magento_Catalog::catalog'], $extra['nebulaPinnedMenuItems']);
    }

    public function testReorderingAlsoPreservesTheRestOfExtra(): void
    {
        $items = $this->pinnedItems([
            'gridBookmarks' => ['keep' => 1],
            'nebulaPinnedMenuItems' => ['a', 'b', 'c'],
        ]);

        $items->reorder(['c', 'a', 'b']);
        $extra = $this->savedExtra();

        $this->assertSame(['c', 'a', 'b'], $extra['nebulaPinnedMenuItems']);
        $this->assertSame(['keep' => 1], $extra['gridBookmarks']);
    }

    /** The client posts a list; a keyed array would break the same way as above. */
    public function testReorderNormalisesToAList(): void
    {
        $items = $this->pinnedItems([]);
        $items->reorder([3 => 'c', 1 => 'a']);

        $this->assertSame(['c', 'a'], $this->savedExtra()['nebulaPinnedMenuItems']);
    }

    /**
     * The session can be gone by the time an async pin request lands. Every
     * entry point has to survive that without fataling the menu.
     */
    public function testEveryEntryPointSurvivesNoSessionUser(): void
    {
        $items = $this->pinnedItems(false);

        $this->assertSame([], $items->getPinnedIds());
        $this->assertFalse($items->isPinned('a'));
        $this->assertFalse($items->toggle('a'));
        $items->reorder(['a']);

        $this->assertTrue(true, 'reorder() returns void; reaching here means it did not throw');
    }
}
