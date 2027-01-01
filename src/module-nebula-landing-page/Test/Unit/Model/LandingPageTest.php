<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Test\Unit\Model;

use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Model\Context;
use Magento\Framework\Registry;
use PHPUnit\Framework\TestCase;
use Nebula\LandingPage\Api\V1\Data\LandingPageInterface;
use Nebula\LandingPage\Api\V1\Data\StoreUrlKeyInterface;
use Nebula\LandingPage\Model\LandingPage;

class LandingPageTest extends TestCase
{
    /**
     * AbstractModel::_init() reaches for the ObjectManager to bind the resource model, which no
     * unit test has. Skipping _construct() leaves every getter and setter under test as the real
     * one and drops only the DI plumbing.
     */
    private function page(): LandingPage
    {
        $context = $this->createStub(Context::class);
        $context->method('getEventDispatcher')->willReturn($this->createStub(ManagerInterface::class));

        return new class (
            $context,
            $this->createMock(Registry::class)
        ) extends LandingPage {
            protected function _construct(): void
            {
            }
        };
    }

    public function testDefaultsAreTheSafeOnesWhenNothingIsSet(): void
    {
        $page = $this->page();

        self::assertSame(LandingPageInterface::DISPLAY_MODE_BOTH, $page->getDisplayMode());
        self::assertSame(LandingPageInterface::CANONICAL_SELF, $page->getCanonicalMode());
        self::assertSame(LandingPageInterface::SOURCE_MANUAL, $page->getSource());
        self::assertSame('INDEX,FOLLOW', $page->getRobots());
        self::assertFalse($page->getIsActive());
        self::assertSame([], $page->getStoreIds());
    }

    /**
     * is_active is a smallint column, so the setter has to write 1/0 rather than a PHP bool, or
     * the value round-trips through the database as an empty string.
     */
    public function testIsActiveIsStoredAsAnInteger(): void
    {
        $page = $this->page();

        $page->setIsActive(true);
        self::assertSame(1, $page->getData(LandingPageInterface::IS_ACTIVE));
        self::assertTrue($page->getIsActive());

        $page->setIsActive(false);
        self::assertSame(0, $page->getData(LandingPageInterface::IS_ACTIVE));
        self::assertFalse($page->getIsActive());
    }

    public function testStoreIdsAreNormalisedToUniqueIntegers(): void
    {
        $page = $this->page();
        $page->setStoreIds(['1', 1, '2', 0]);

        self::assertSame([1, 2, 0], $page->getStoreIds());
    }

    /**
     * A single scalar store id is what a form post looks like before anyone normalises it.
     */
    public function testASingleStoreIdReadsBackAsAList(): void
    {
        $page = $this->page();
        $page->setData(LandingPageInterface::STORE_IDS, '3');

        self::assertSame([3], $page->getStoreIds());
    }

    public function testNullableGettersDoNotInventEmptyStrings(): void
    {
        $page = $this->page();

        self::assertNull($page->getPageId());
        self::assertNull($page->getTitle());
        self::assertNull($page->getUrlKey());
        self::assertNull($page->getContent());
        self::assertNull($page->getActiveFrom());
        self::assertNull($page->getActiveTo());
    }

    /**
     * The distinction the resource model saves on: a page that was never given a store assignment
     * has no store_ids key at all, and that is not the same as an empty selection. Treating the
     * two alike deleted the assignment of every page saved by anything but the form, which
     * deleted its URL rewrites and took it off the storefront with nothing logged.
     */
    public function testAnUnsetStoreAssignmentIsDistinguishableFromAnEmptyOne(): void
    {
        $page = $this->page();
        self::assertFalse($page->hasData(LandingPageInterface::STORE_IDS));
        self::assertSame([], $page->getStoreIds());

        $page->setStoreIds([]);
        self::assertTrue($page->hasData(LandingPageInterface::STORE_IDS));
        self::assertSame([], $page->getStoreIds());
    }

    /** The hub relation is written on the same rule, so it needs the same distinction. */
    public function testAnUnsetHubIsDistinguishableFromAnEmptyOne(): void
    {
        $page = $this->page();
        self::assertFalse($page->hasData(LandingPageInterface::HUB_PAGE_IDS));
        self::assertSame([], $page->getHubPageIds());

        $page->setHubPageIds([]);
        self::assertTrue($page->hasData(LandingPageInterface::HUB_PAGE_IDS));
        self::assertSame([], $page->getHubPageIds());
    }

    public function testAHubKeepsTheOrderItWasGivenAndDropsDuplicates(): void
    {
        $page = $this->page();
        $page->setHubPageIds([7, 3, 7, 5]);

        self::assertSame([7, 3, 5], $page->getHubPageIds());
    }

    /**
     * A hub linking to itself is a link to the page the shopper is already reading, and the
     * foreign key cannot refuse the row.
     */
    public function testAPageCannotListItself(): void
    {
        // setId, not setPageId: _construct() is skipped here, so the id field is still the
        // framework default rather than page_id.
        $page = $this->page();
        $page->setId(4);
        $page->setHubPageIds([3, 4, 5]);

        self::assertSame([3, 5], $page->getHubPageIds());
    }

    public function testIdentitiesCarryTheCacheTagOnlyOnceThePageHasAnId(): void
    {
        $page = $this->page();
        self::assertSame([], $page->getIdentities());

        $page->setId(4);
        self::assertSame(['nebula_lp_4'], $page->getIdentities());
    }

    public function testSavingAHubAlsoPurgesThePagesItLists(): void
    {
        $page = $this->page();
        $page->setId(4);
        $page->setHubPageIds([7, 9]);

        self::assertSame(['nebula_lp_4', 'nebula_lp_7', 'nebula_lp_9'], $page->getIdentities());
    }

    /**
     * A row for store 0 could never be visited, and an empty key would shadow the default rather
     * than fall back to it.
     */
    public function testStoreUrlKeysKeepOnlyRealStoreViewsWithAKey(): void
    {
        $page = $this->page();

        $page->replaceStoreUrlKeyMap([0 => 'admin', 1 => 'black-friday', 2 => '', '3' => 'zwarte-vrijdag']);

        self::assertSame([1 => 'black-friday', 3 => 'zwarte-vrijdag'], $page->storeUrlKeyMap());
    }

    public function testStoreUrlKeysTravelAsStoreIdAndKeyPairs(): void
    {
        $page = $this->page();
        $page->replaceStoreUrlKeyMap([3 => 'zwarte-vrijdag', 1 => 'black-friday']);

        $pairs = array_map(
            static fn (StoreUrlKeyInterface $key): array => [$key->getStoreId(), $key->getUrlKey()],
            $page->getStoreUrlKeys()
        );

        self::assertSame([[3, 'zwarte-vrijdag'], [1, 'black-friday']], $pairs);
    }

    public function testNewPageWithoutLayoutGetsTheFilterReadyDefault(): void
    {
        $page = $this->page();

        $page->beforeSave();

        self::assertSame(LandingPageInterface::LAYOUT_DEFAULT, $page->getLayout());
    }

    public function testNewPageKeepsAnExplicitLayout(): void
    {
        $page = $this->page();
        $page->setLayout('1column');

        $page->beforeSave();

        self::assertSame('1column', $page->getLayout());
    }

    public function testExistingPageIsNeverGivenTheDefault(): void
    {
        $page = $this->page();
        $page->setId(7);
        $page->setData(LandingPageInterface::LAYOUT, '');

        $page->beforeSave();

        self::assertSame('', $page->getLayout());
    }
}
