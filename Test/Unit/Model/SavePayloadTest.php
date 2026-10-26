<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Test\Unit\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Filter\TranslitUrl;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use PHPUnit\Framework\TestCase;
use Nebula\LandingPage\Api\V1\Data\LandingPageInterface;
use Nebula\LandingPage\Model\CampaignTime;
use Nebula\LandingPage\Model\OgImage;
use Nebula\LandingPage\Model\SavePayload;
use Nebula\LandingPage\Model\UrlKey;

class SavePayloadTest extends TestCase
{
    private SavePayload $payload;

    protected function setUp(): void
    {
        $timezone = $this->createMock(TimezoneInterface::class);
        $timezone->method('getConfigTimezone')->willReturn('Europe/Amsterdam');

        $this->payload = new SavePayload(
            new UrlKey(new TranslitUrl($this->createMock(ScopeConfigInterface::class))),
            new CampaignTime($timezone),
            $this->createStub(OgImage::class)
        );
    }

    /**
     * The whole point of the whitelist: a crafted POST cannot reach a column the form does not
     * expose, and above all cannot repoint the save at another row by sending page_id.
     */
    public function testOnlyWhitelistedFieldsSurvive(): void
    {
        $fields = $this->payload->fields([
            'title' => 'Black Friday',
            'page_id' => 99,
            'created_at' => '1999-01-01 00:00:00',
            'source' => 'generated',
            'is_admin' => 1,
        ]);

        self::assertSame(['title' => 'Black Friday'], $fields);
        self::assertArrayNotHasKey(LandingPageInterface::PAGE_ID, $fields);
        self::assertArrayNotHasKey(LandingPageInterface::SOURCE, $fields);
    }

    public function testTheUrlKeyIsNormalisedOnTheWayIn(): void
    {
        $fields = $this->payload->fields(['url_key' => '  Black Friday 2026 ']);

        self::assertSame('black-friday-2026', $fields['url_key']);
    }

    /**
     * An untouched date input posts "". Left alone it lands in a timestamp column as 1970, which
     * silently puts the campaign window in the past and takes the page off the storefront.
     */
    public function testAnEmptyCampaignWindowBecomesNullAndNot1970(): void
    {
        $fields = $this->payload->fields([
            'active_from' => '',
            'active_to' => '   ',
        ]);

        self::assertNull($fields['active_from']);
        self::assertNull($fields['active_to']);
    }

    /**
     * The merchant types store time and the columns hold UTC. Amsterdam is UTC+1 in winter and
     * UTC+2 in summer, so both sides of the clock change are covered.
     */
    public function testACampaignWindowIsTypedInStoreTimeAndStoredInUtc(): void
    {
        $fields = $this->payload->fields([
            'active_from' => '2026-07-01 09:30',
            'active_to' => '2026-12-01 23:59:59',
        ]);

        self::assertSame('2026-07-01 07:30:00', $fields['active_from']);
        self::assertSame('2026-12-01 22:59:59', $fields['active_to']);
    }

    public function testACampaignDateThatIsNotADateIsRefusedByName(): void
    {
        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('Live Until is not a valid date and time.');

        $this->payload->fields(['active_to' => '2026-13-45 99:99']);
    }

    public function testOnlyThe301And302RedirectsAreKept(): void
    {
        self::assertSame(301, $this->payload->fields(['window_redirect_type' => '301'])['window_redirect_type']);
        self::assertSame(302, $this->payload->fields(['window_redirect_type' => '302'])['window_redirect_type']);
        self::assertNull($this->payload->fields(['window_redirect_type' => '307'])['window_redirect_type']);
        self::assertNull($this->payload->fields(['window_redirect_type' => ''])['window_redirect_type']);
    }

    public function testARedirectTargetMustNameAPageOrACategory(): void
    {
        self::assertSame(
            'category:12',
            $this->payload->fields(['window_redirect_target' => 'category:12'])['window_redirect_target']
        );
        self::assertSame(
            'cms_page:3',
            $this->payload->fields(['window_redirect_target' => ' cms_page:3 '])['window_redirect_target']
        );
        self::assertNull($this->payload->fields(['window_redirect_target' => 'product:4'])['window_redirect_target']);
        self::assertNull($this->payload->fields(['window_redirect_target' => 'https://evil.example'])['window_redirect_target']);
        self::assertNull($this->payload->fields(['window_redirect_target' => ''])['window_redirect_target']);
    }

    public function testStoreIdsComeBackAsIntegers(): void
    {
        self::assertSame([1, 2], $this->payload->storeIds(['store_id' => ['1', '2']]));
        self::assertSame([0], $this->payload->storeIds(['store_id' => '0']));
    }

    /**
     * An absent key means the field was never rendered, which is not the same as clearing it.
     */
    public function testAnAbsentStoreFieldIsNotAnEmptySelection(): void
    {
        self::assertSame([], $this->payload->storeIds(['title' => 'no store field here']));
    }

    /**
     * applyTo is what the controller actually calls, so the whitelist has to hold there too:
     * a posted page_id must never reach a setter.
     */
    public function testApplyToWritesOnlyWhitelistedFieldsThroughSetters(): void
    {
        $page = $this->createMock(LandingPageInterface::class);

        $page->expects(self::once())->method('setTitle')->with('Black Friday');
        $page->expects(self::once())->method('setUrlKey')->with('black-friday');
        $page->expects(self::once())->method('setIsActive')->with(true);
        $page->expects(self::once())->method('setStoreIds')->with([1]);
        $page->expects(self::never())->method('setPageId');
        $page->expects(self::never())->method('setSource');

        $this->payload->applyTo($page, [
            'title' => 'Black Friday',
            'url_key' => 'Black Friday',
            'is_active' => '1',
            'store_id' => ['1'],
            'page_id' => 99,
            'source' => 'generated',
        ]);
    }

    /**
     * A field the form did not post is left alone rather than blanked, so a partial form cannot
     * quietly wipe the columns it does not render.
     */
    public function testApplyToLeavesUnpostedFieldsUntouched(): void
    {
        $page = $this->createMock(LandingPageInterface::class);

        $page->expects(self::once())->method('setTitle')->with('Just a title');
        $page->expects(self::never())->method('setMetaTitle');
        $page->expects(self::never())->method('setContent');
        $page->expects(self::never())->method('setRobots');

        $this->payload->applyTo($page, ['title' => 'Just a title', 'store_id' => ['1']]);
    }

    public function testApplyToNullsAnEmptyCampaignWindow(): void
    {
        $page = $this->createMock(LandingPageInterface::class);

        $page->expects(self::once())->method('setActiveFrom')->with(null);
        $page->expects(self::once())->method('setActiveTo')->with(null);

        $this->payload->applyTo($page, ['active_from' => '', 'active_to' => '', 'store_id' => ['1']]);
    }

    /**
     * A page saved without a store view gets no URL rewrite and resolves nowhere, silently.
     */
    public function testASaveWithoutAStoreViewIsRefused(): void
    {
        $page = $this->createMock(LandingPageInterface::class);
        $page->expects(self::never())->method('setTitle');

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('Select at least one store view.');

        $this->payload->applyTo($page, ['title' => 'No store']);
    }

    /**
     * The product picker posts an array of SKUs; the column stores one per line. Without this the
     * saved value would be the string "Array".
     */
    public function testThePickerArrayBecomesOneSkuPerLine(): void
    {
        $fields = $this->payload->fields(['sku_list' => ['24-MB01', ' 24-WB04 ', '', '24-UG06']]);

        self::assertSame("24-MB01\n24-WB04\n24-UG06", $fields['sku_list']);
    }

    public function testATypedSkuListIsStillAcceptedUnchanged(): void
    {
        $fields = $this->payload->fields(['sku_list' => "24-MB01\n24-WB04"]);

        self::assertSame("24-MB01\n24-WB04", $fields['sku_list']);
    }

    public function testTheHubPickerPostsPageIdsInTheMerchantsOrder(): void
    {
        self::assertSame([7, 3, 5], $this->payload->hubPageIds(['hub_page_ids' => ['7', '3', '5']]));
    }

    /**
     * The picker emits no input once the last page is removed, so an absent key has to mean an
     * empty hub. This is the opposite of the resource model's rule, and deliberately so: there the
     * caller is any script, here it is a form that always posts the whole selection.
     */
    public function testAnAbsentHubKeyIsAnEmptyHub(): void
    {
        self::assertSame([], $this->payload->hubPageIds([]));
    }

    public function testNonIdsAreDroppedRatherThanSavedAsZero(): void
    {
        self::assertSame([3], $this->payload->hubPageIds(['hub_page_ids' => ['3', '', 'abc', '0']]));
    }

    public function testTheHubHeadingIsWhitelisted(): void
    {
        $fields = $this->payload->fields(['hub_title' => 'Shop the campaign']);

        self::assertSame('Shop the campaign', $fields['hub_title']);
    }

    public function testTheHeadingIsWhitelisted(): void
    {
        self::assertSame(['heading' => 'Black Friday'], $this->payload->fields(['heading' => 'Black Friday']));
    }

    /**
     * Stored as null, not "", so the storefront falls back to the name.
     */
    public function testAnEmptyHeadingIsStoredAsNull(): void
    {
        $page = $this->createMock(LandingPageInterface::class);
        $page->expects(self::once())->method('setHeading')->with(null);

        $this->payload->applyTo($page, ['heading' => '  ', 'store_id' => ['1']]);
    }

    public function testAnEmptyUrlKeyIsGeneratedFromTheHeading(): void
    {
        $page = $this->createMock(LandingPageInterface::class);
        $page->method('getHeading')->willReturn('Café Week');
        $page->method('getTitle')->willReturn('Promo test');
        $page->expects(self::once())->method('setUrlKey')->with('cafe-week');

        $this->payload->applyTo($page, ['title' => 'Promo test', 'heading' => 'Café Week', 'url_key' => '', 'store_id' => ['1']]);
    }

    public function testWithoutAHeadingTheUrlKeyIsGeneratedFromTheName(): void
    {
        $page = $this->createMock(LandingPageInterface::class);
        $page->method('getTitle')->willReturn('Summer Sale 50/50');
        $page->expects(self::once())->method('setUrlKey')->with('summer-sale-50-50');

        $this->payload->applyTo($page, ['title' => 'Summer Sale 50/50', 'url_key' => ' ', 'store_id' => ['1']]);
    }

    /**
     * A page saved before the product rules may hold a key they would rewrite. Posting it back
     * unchanged must not move the page to another URL.
     */
    public function testAnUnchangedKeyIsKeptAsStored(): void
    {
        $page = $this->createMock(LandingPageInterface::class);
        $page->method('getUrlKey')->willReturn('черная-пятница');
        $page->expects(self::never())->method('setUrlKey');

        $this->payload->applyTo($page, ['url_key' => 'черная-пятница', 'store_id' => ['1']]);
    }

    public function testAChangedKeyFollowsTheProductRules(): void
    {
        $page = $this->createMock(LandingPageInterface::class);
        $page->method('getUrlKey')->willReturn('black-friday');
        $page->expects(self::once())->method('setUrlKey')->with('chernaja-pjatnica');

        $this->payload->applyTo($page, ['url_key' => 'Черная Пятница', 'store_id' => ['1']]);
    }

    /**
     * A heading in a script the transliteration cannot reach yields no key at all, and a page
     * without one is saved but never routed. Refusing says so.
     */
    public function testAKeyThatCannotBeGeneratedIsRefused(): void
    {
        $page = $this->createMock(LandingPageInterface::class);
        $page->method('getHeading')->willReturn('日本語');

        $this->expectException(LocalizedException::class);

        $this->payload->applyTo($page, ['heading' => '日本語', 'url_key' => '', 'store_id' => ['1']]);
    }

    /**
     * The per view inputs post as store_url_keys[store id]. Empty means "use the default key".
     */
    public function testStoreUrlKeysAreNormalisedPerStoreView(): void
    {
        self::assertSame(
            [1 => 'zwarte-vrijdag', 2 => ''],
            $this->payload->storeUrlKeys(['store_url_keys' => ['1' => ' Zwarte Vrijdag ', '2' => '', '0' => 'all', 'x' => 'y']])
        );
    }

    /**
     * A form or script that does not render the per view inputs must not reset every view to the
     * default key.
     */
    public function testAbsentStoreUrlKeysAreNotAnEmptyList(): void
    {
        self::assertNull($this->payload->storeUrlKeys(['store_id' => ['1']]));

        $page = $this->createMock(LandingPageInterface::class);
        $page->expects(self::never())->method('replaceStoreUrlKeyMap');

        $this->payload->applyTo($page, ['title' => 'Black Friday', 'store_id' => ['1']]);
    }

    /**
     * The posted keys replace the loaded ones before the repository fills in the default for the
     * views left empty, so an emptied input goes back to following the default.
     */
    public function testApplyToSetsOnlyTheViewsWithTheirOwnKey(): void
    {
        $page = $this->createMock(LandingPageInterface::class);
        $page->method('getUrlKey')->willReturn('black-friday');
        $page->expects(self::once())->method('replaceStoreUrlKeyMap')->with([1 => 'zwarte-vrijdag']);

        $this->payload->applyTo($page, [
            'url_key' => 'black-friday',
            'store_id' => ['1', '2', '3'],
            'store_url_keys' => ['1' => 'Zwarte Vrijdag', '2' => '', '3' => 'black-friday'],
        ]);
    }

    /**
     * As with the default key: a view's key saved before the product rules is posted back unchanged
     * and must not move that view to another URL.
     */
    public function testAnUnchangedStoreUrlKeyIsKeptAsStored(): void
    {
        $page = $this->createMock(LandingPageInterface::class);
        $page->method('getUrlKey')->willReturn('black-friday');
        $page->method('storeUrlKeyMap')->willReturn([2 => 'черная-пятница']);
        $page->expects(self::once())->method('replaceStoreUrlKeyMap')->with([2 => 'черная-пятница', 3 => 'chernaja-pjatnica']);

        $this->payload->applyTo($page, [
            'url_key' => 'black-friday',
            'store_id' => ['2', '3'],
            'store_url_keys' => ['2' => 'черная-пятница', '3' => 'Черная Пятница'],
        ]);
    }

    public function testTheShareImageIsLeftAloneWhenTheFieldIsAbsent(): void
    {
        $page = $this->createMock(LandingPageInterface::class);
        $page->expects(self::never())->method('setOgImage');

        $this->payload->applyTo($page, ['title' => 'x', 'url_key' => 'x', 'store_id' => [1]]);
    }
}
