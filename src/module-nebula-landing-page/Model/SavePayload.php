<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Model;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Phrase;
use Nebula\LandingPage\Api\V1\Data\LandingPageInterface;

/**
 * Turns a raw admin form POST into the data the entity may accept.
 *
 * This lives outside the controller so the two rules that actually matter can be tested without
 * standing up a Magento action: the field whitelist, and the fact that an empty date field means
 * "no boundary" rather than 1970.
 */
class SavePayload
{
    /**
     * Fields the form may persist. The primary key is excluded on purpose: it comes from the URL,
     * never the request body, so a crafted POST cannot repoint a save at another row.
     *
     * @var string[]
     */
    private const ALLOWED_FIELDS = [
        LandingPageInterface::TITLE,
        LandingPageInterface::HEADING,
        LandingPageInterface::URL_KEY,
        LandingPageInterface::IS_ACTIVE,
        LandingPageInterface::CONTENT,
        LandingPageInterface::LAYOUT,
        LandingPageInterface::DISPLAY_MODE,
        LandingPageInterface::SKU_LIST,
        LandingPageInterface::HUB_TITLE,
        LandingPageInterface::ROBOTS,
        LandingPageInterface::CANONICAL_MODE,
        LandingPageInterface::CANONICAL_URL,
        LandingPageInterface::META_TITLE,
        LandingPageInterface::META_DESCRIPTION,
        LandingPageInterface::META_KEYWORDS,
        LandingPageInterface::ACTIVE_FROM,
        LandingPageInterface::ACTIVE_TO,
        LandingPageInterface::WINDOW_REDIRECT_TYPE,
        LandingPageInterface::WINDOW_REDIRECT_TARGET,
    ];

    /** Timestamp columns reject "", which is what an untouched date input posts. */
    private const NULLABLE_DATES = [
        LandingPageInterface::ACTIVE_FROM => 'Live From',
        LandingPageInterface::ACTIVE_TO => 'Live Until',
    ];

    private const REDIRECT_TYPES = [301, 302];

    public function __construct(
        private readonly UrlKey $urlKey,
        private readonly CampaignTime $campaignTime,
        private readonly OgImage $ogImage
    ) {
    }

    /**
     * The whitelisted columns, taken from the post by intersection.
     *
     * **An absent key here leaves the stored column alone**, because a key that is not in `$post`
     * is not in `$data` and its setter is never called. That is the opposite of `hubPageIds()`,
     * where absence means empty, and the two are deliberate rather than inconsistent: a **column**
     * is only as good as what was sent for it, while a **relation** is replaced wholesale by
     * whatever the picker submitted, so an emptied picker has to be able to clear it.
     *
     * Say which kind a new field is before adding it. Absence is invisible in a diff and neither
     * meaning announces itself — that ambiguity is what #237 and #246 are about, and `sku_list`
     * only stopped being exposed to it when #245 made its picker always post.
     *
     * @param array<string, mixed> $post
     * @return array<string, mixed>
     * @throws LocalizedException when a campaign date is not a date and time
     */
    public function fields(array $post): array
    {
        $data = array_intersect_key($post, array_flip(self::ALLOWED_FIELDS));

        if (isset($data[LandingPageInterface::URL_KEY])) {
            $data[LandingPageInterface::URL_KEY] =
                $this->urlKey->normalise((string) $data[LandingPageInterface::URL_KEY]);
        }

        // The product picker posts sku_list as an array of SKUs. The column stores one per line,
        // which is also what a merchant pasting from a spreadsheet produces, so the array is
        // joined rather than the column being changed to hold JSON.
        if (isset($data[LandingPageInterface::SKU_LIST]) && is_array($data[LandingPageInterface::SKU_LIST])) {
            $skus = array_filter(
                array_map('trim', array_map('strval', $data[LandingPageInterface::SKU_LIST])),
                static fn (string $sku): bool => $sku !== ''
            );
            $data[LandingPageInterface::SKU_LIST] = implode("\n", $skus);
        }

        foreach (self::NULLABLE_DATES as $key => $label) {
            if (!array_key_exists($key, $data)) {
                continue;
            }
            $value = trim((string) $data[$key]);
            $data[$key] = $value === '' ? null : $this->campaignTime->toUtc($value, (string) __($label));
        }

        if (array_key_exists(LandingPageInterface::WINDOW_REDIRECT_TYPE, $data)) {
            $type = (int) $data[LandingPageInterface::WINDOW_REDIRECT_TYPE];
            $data[LandingPageInterface::WINDOW_REDIRECT_TYPE] = in_array($type, self::REDIRECT_TYPES, true) ? $type : null;
        }

        if (array_key_exists(LandingPageInterface::WINDOW_REDIRECT_TARGET, $data)) {
            $target = trim((string) $data[LandingPageInterface::WINDOW_REDIRECT_TARGET]);
            $data[LandingPageInterface::WINDOW_REDIRECT_TARGET] =
                WindowRedirect::isTarget($target) ? $target : null;
        }

        return $data;
    }

    /**
     * Write the filtered payload onto the entity through its typed setters.
     *
     * Deliberately not addData(): every field that reaches the row is named here, so the
     * whitelist is enforced by construction rather than by remembering to keep two lists in step.
     *
     * @param array<string, mixed> $post
     * @throws LocalizedException when no store view is selected, or the URL key is empty and nothing
     *     can be generated
     */
    public function applyTo(LandingPageInterface $page, array $post): void
    {
        // An emptied multiselect posts no key at all, so absence is refused like an empty list:
        // a page without store views saves fine and then resolves nowhere.
        $storeIds = $this->storeIds($post);
        if ($storeIds === []) {
            throw new LocalizedException(new Phrase('Select at least one store view.'));
        }

        $fields = $this->fields($post);

        if (array_key_exists(LandingPageInterface::TITLE, $fields)) {
            $page->setTitle((string) $fields[LandingPageInterface::TITLE]);
        }
        if (array_key_exists(LandingPageInterface::HEADING, $fields)) {
            $heading = trim((string) $fields[LandingPageInterface::HEADING]);
            $page->setHeading($heading === '' ? null : $heading);
        }
        if (array_key_exists(LandingPageInterface::URL_KEY, $fields)) {
            $this->applyUrlKey(
                $page,
                (string) $post[LandingPageInterface::URL_KEY],
                (string) $fields[LandingPageInterface::URL_KEY]
            );
        }
        if (array_key_exists(LandingPageInterface::IS_ACTIVE, $fields)) {
            $page->setIsActive((bool) $fields[LandingPageInterface::IS_ACTIVE]);
        }
        if (array_key_exists(LandingPageInterface::CONTENT, $fields)) {
            $page->setContent($this->nullableString($fields[LandingPageInterface::CONTENT]));
        }
        if (array_key_exists(LandingPageInterface::LAYOUT, $fields)) {
            $page->setLayout((string) $fields[LandingPageInterface::LAYOUT]);
        }
        if (array_key_exists(LandingPageInterface::DISPLAY_MODE, $fields)) {
            $page->setDisplayMode((string) $fields[LandingPageInterface::DISPLAY_MODE]);
        }
        if (array_key_exists(LandingPageInterface::SKU_LIST, $fields)) {
            $page->setSkuList($this->nullableString($fields[LandingPageInterface::SKU_LIST]));
        }
        if (array_key_exists(LandingPageInterface::HUB_TITLE, $fields)) {
            $page->setHubTitle($this->nullableString($fields[LandingPageInterface::HUB_TITLE]));
        }
        if (array_key_exists(LandingPageInterface::ROBOTS, $fields)) {
            $page->setRobots((string) $fields[LandingPageInterface::ROBOTS]);
        }
        if (array_key_exists(LandingPageInterface::CANONICAL_MODE, $fields)) {
            $page->setCanonicalMode((string) $fields[LandingPageInterface::CANONICAL_MODE]);
        }
        if (array_key_exists(LandingPageInterface::CANONICAL_URL, $fields)) {
            $page->setCanonicalUrl($this->nullableString($fields[LandingPageInterface::CANONICAL_URL]));
        }
        if (array_key_exists(LandingPageInterface::META_TITLE, $fields)) {
            $page->setMetaTitle($this->nullableString($fields[LandingPageInterface::META_TITLE]));
        }
        if (array_key_exists(LandingPageInterface::META_DESCRIPTION, $fields)) {
            $page->setMetaDescription($this->nullableString($fields[LandingPageInterface::META_DESCRIPTION]));
        }
        if (array_key_exists(LandingPageInterface::META_KEYWORDS, $fields)) {
            $page->setMetaKeywords($this->nullableString($fields[LandingPageInterface::META_KEYWORDS]));
        }
        // Read from the post rather than the whitelist: the image field posts rows, not a scalar.
        if (array_key_exists(LandingPageInterface::OG_IMAGE, $post)) {
            $page->setOgImage($this->ogImage->fromPost($post[LandingPageInterface::OG_IMAGE], $page->getOgImage()));
        }
        if (array_key_exists(LandingPageInterface::ACTIVE_FROM, $fields)) {
            $page->setActiveFrom($this->nullableString($fields[LandingPageInterface::ACTIVE_FROM]));
        }
        if (array_key_exists(LandingPageInterface::ACTIVE_TO, $fields)) {
            $page->setActiveTo($this->nullableString($fields[LandingPageInterface::ACTIVE_TO]));
        }
        if (array_key_exists(LandingPageInterface::WINDOW_REDIRECT_TYPE, $fields)) {
            $page->setWindowRedirectType($fields[LandingPageInterface::WINDOW_REDIRECT_TYPE]);
        }
        if (array_key_exists(LandingPageInterface::WINDOW_REDIRECT_TARGET, $fields)) {
            $page->setWindowRedirectTarget($fields[LandingPageInterface::WINDOW_REDIRECT_TARGET]);
        }

        $page->setStoreIds($storeIds);
        $page->setHubPageIds($this->hubPageIds($post));

        $storeUrlKeys = $this->storeUrlKeys($post);
        if ($storeUrlKeys !== null) {
            $page->replaceStoreUrlKeyMap($this->ownStoreUrlKeys($page, $post, $storeUrlKeys));
        }
    }

    /**
     * The URL key per store view, keyed by store id. An empty key means the view uses the default.
     *
     * Absent is null and not an empty list, like a column and unlike hubPageIds(): the inputs always
     * post once rendered, so only a caller that does not render them omits the key, and that must
     * not reset every view to the default.
     *
     * @param array<string, mixed> $post
     * @return array<int, string>|null
     */
    public function storeUrlKeys(array $post): ?array
    {
        $value = $post[LandingPageInterface::STORE_URL_KEYS] ?? null;
        if (!is_array($value)) {
            return null;
        }

        $keys = [];
        foreach ($value as $storeId => $urlKey) {
            if (is_numeric($storeId) && (int) $storeId > 0) {
                $keys[(int) $storeId] = $this->urlKey->normalise((string) $urlKey);
            }
        }

        return $keys;
    }

    /**
     * Drop the views that follow the default, so StoreUrlKey::fill() gives them the default and a
     * later change of it moves them along. A key posted back unchanged is kept as stored, for the
     * same reason as in applyUrlKey().
     *
     * @param array<string, mixed> $post
     * @param array<int, string> $storeUrlKeys normalised, from storeUrlKeys()
     * @return array<int, string>
     */
    private function ownStoreUrlKeys(LandingPageInterface $page, array $post, array $storeUrlKeys): array
    {
        $stored = $page->storeUrlKeyMap();
        $default = (string) $page->getUrlKey();
        $keys = [];

        foreach ($storeUrlKeys as $storeId => $urlKey) {
            $posted = trim((string) $post[LandingPageInterface::STORE_URL_KEYS][$storeId]);
            if ($posted !== '' && $posted === ($stored[$storeId] ?? null)) {
                $urlKey = $posted;
            }
            if ($urlKey !== '' && $urlKey !== $default) {
                $keys[$storeId] = $urlKey;
            }
        }

        return $keys;
    }

    /**
     * An empty key is generated from the heading, else the title, as a product's is from its name.
     *
     * A key posted back unchanged is kept as stored: pages saved before the product rules may hold
     * a key those rules would rewrite, and a plain resave must not move them to another URL.
     */
    private function applyUrlKey(LandingPageInterface $page, string $posted, string $normalised): void
    {
        if (trim($posted) !== '' && trim($posted) === (string) $page->getUrlKey()) {
            return;
        }

        if ($normalised === '') {
            $source = trim((string) $page->getHeading()) ?: (string) $page->getTitle();
            $normalised = $this->urlKey->fromText($source);
        }

        if ($normalised === '') {
            throw new LocalizedException(
                new Phrase('A URL key could not be made from the heading or the name. Enter one.')
            );
        }

        $page->setUrlKey($normalised);
    }

    private function nullableString(mixed $value): ?string
    {
        return $value === null ? null : (string) $value;
    }

    /**
     * The pages a hub lists.
     *
     * Read straight from the post rather than through the field whitelist, because it is a
     * relation and not a column. An absent key is an empty list here and not an untouched one: the
     * picker emits no input at all once the merchant has removed the last page, and that is
     * exactly the save that has to clear the relation.
     *
     * @param array<string, mixed> $post
     * @return int[]
     */
    public function hubPageIds(array $post): array
    {
        if (!array_key_exists(LandingPageInterface::HUB_PAGE_IDS, $post)) {
            return [];
        }

        $value = $post[LandingPageInterface::HUB_PAGE_IDS];
        $ids = array_map('intval', is_array($value) ? $value : [$value]);

        return array_values(array_filter($ids, static fn (int $id): bool => $id > 0));
    }

    /**
     * The store multiselect posts as store_id while the entity carries a list.
     *
     * @param array<string, mixed> $post
     * @return int[]
     */
    public function storeIds(array $post): array
    {
        if (!array_key_exists('store_id', $post)) {
            return [];
        }

        $value = $post['store_id'];

        return array_map('intval', is_array($value) ? $value : [$value]);
    }
}
