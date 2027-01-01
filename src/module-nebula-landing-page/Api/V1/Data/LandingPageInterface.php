<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Api\V1\Data;

use Magento\Framework\Api\ExtensibleDataInterface;

/**
 * One landing page. Store assignment travels with the entity as an array of store ids, where
 * [0] means every store view, matching how CMS pages express the same thing.
 *
 * The title is the internal name the admin lists; shoppers see the heading, falling back to the
 * title when it is empty.
 */
interface LandingPageInterface extends ExtensibleDataInterface
{
    public const PAGE_ID = 'page_id';
    public const TITLE = 'title';
    public const HEADING = 'heading';
    public const URL_KEY = 'url_key';
    public const IS_ACTIVE = 'is_active';
    public const CONTENT = 'content';
    public const LAYOUT = 'layout';
    public const DISPLAY_MODE = 'display_mode';
    public const SKU_LIST = 'sku_list';
    public const HUB_TITLE = 'hub_title';
    public const ROBOTS = 'robots';
    public const CANONICAL_MODE = 'canonical_mode';
    public const CANONICAL_URL = 'canonical_url';
    public const META_TITLE = 'meta_title';
    public const META_DESCRIPTION = 'meta_description';
    public const META_KEYWORDS = 'meta_keywords';
    public const OG_IMAGE = 'og_image';
    public const SOURCE = 'source';
    public const ACTIVE_FROM = 'active_from';
    public const ACTIVE_TO = 'active_to';
    public const WINDOW_REDIRECT_TYPE = 'window_redirect_type';
    public const WINDOW_REDIRECT_TARGET = 'window_redirect_target';
    public const CREATED_AT = 'created_at';
    public const UPDATED_AT = 'updated_at';
    public const STORE_IDS = 'store_ids';
    public const HUB_PAGE_IDS = 'hub_page_ids';
    public const STORE_URL_KEYS = 'store_url_keys';

    public const LAYOUT_DEFAULT = '2columns-left';

    public const DISPLAY_MODE_CONTENT = 'content';
    public const DISPLAY_MODE_PRODUCTS = 'products';
    public const DISPLAY_MODE_BOTH = 'both';

    public const CANONICAL_SELF = 'self';
    public const CANONICAL_NONE = 'none';
    public const CANONICAL_CUSTOM = 'custom';

    /** Full page cache tag prefix. Suffixed with the page id, per page. */
    public const CACHE_TAG = 'nebula_lp';

    public const SOURCE_MANUAL = 'manual';
    public const SOURCE_GENERATED = 'generated';

    /**
     * @return int|null
     */
    public function getPageId(): ?int;

    /**
     * @param int $pageId
     * @return $this
     */
    public function setPageId(int $pageId): self;

    /**
     * @return string|null
     */
    public function getTitle(): ?string;

    /**
     * @param string $title
     * @return $this
     */
    public function setTitle(string $title): self;

    /**
     * @return string|null
     */
    public function getHeading(): ?string;

    /**
     * @param string|null $heading
     * @return $this
     */
    public function setHeading(?string $heading): self;

    /**
     * @return string|null
     */
    public function getUrlKey(): ?string;

    /**
     * @param string $urlKey
     * @return $this
     */
    public function setUrlKey(string $urlKey): self;

    /**
     * @return bool
     */
    public function getIsActive(): bool;

    /**
     * @param bool $isActive
     * @return $this
     */
    public function setIsActive(bool $isActive): self;

    /**
     * @return string|null
     */
    public function getContent(): ?string;

    /**
     * @param string|null $content
     * @return $this
     */
    public function setContent(?string $content): self;

    /**
     * @return string|null
     */
    public function getLayout(): ?string;

    /**
     * @param string $layout
     * @return $this
     */
    public function setLayout(string $layout): self;

    /**
     * @return string
     */
    public function getDisplayMode(): string;

    /**
     * @param string $displayMode
     * @return $this
     */
    public function setDisplayMode(string $displayMode): self;

    /**
     * @return string|null
     */
    public function getSkuList(): ?string;

    /**
     * @param string|null $skuList
     * @return $this
     */
    public function setSkuList(?string $skuList): self;

    /**
     * @return string|null
     */
    public function getHubTitle(): ?string;

    /**
     * @param string|null $hubTitle
     * @return $this
     */
    public function setHubTitle(?string $hubTitle): self;

    /**
     * @return string
     */
    public function getRobots(): string;

    /**
     * @param string $robots
     * @return $this
     */
    public function setRobots(string $robots): self;

    /**
     * @return string
     */
    public function getCanonicalMode(): string;

    /**
     * @param string $canonicalMode
     * @return $this
     */
    public function setCanonicalMode(string $canonicalMode): self;

    /**
     * @return string|null
     */
    public function getCanonicalUrl(): ?string;

    /**
     * @param string|null $canonicalUrl
     * @return $this
     */
    public function setCanonicalUrl(?string $canonicalUrl): self;

    /**
     * @return string|null
     */
    public function getMetaTitle(): ?string;

    /**
     * @param string|null $metaTitle
     * @return $this
     */
    public function setMetaTitle(?string $metaTitle): self;

    /**
     * @return string|null
     */
    public function getMetaDescription(): ?string;

    /**
     * @param string|null $metaDescription
     * @return $this
     */
    public function setMetaDescription(?string $metaDescription): self;

    /**
     * @return string|null
     */
    public function getMetaKeywords(): ?string;

    /**
     * @param string|null $metaKeywords
     * @return $this
     */
    public function setMetaKeywords(?string $metaKeywords): self;

    /**
     * Share image path under the media directory, or null to fall back to the first product image.
     *
     * @return string|null
     */
    public function getOgImage(): ?string;

    /**
     * @param string|null $ogImage
     * @return $this
     */
    public function setOgImage(?string $ogImage): self;

    /**
     * @return string
     */
    public function getSource(): string;

    /**
     * @param string $source
     * @return $this
     */
    public function setSource(string $source): self;

    /**
     * @return string|null
     */
    public function getActiveFrom(): ?string;

    /**
     * @param string|null $activeFrom
     * @return $this
     */
    public function setActiveFrom(?string $activeFrom): self;

    /**
     * @return string|null
     */
    public function getActiveTo(): ?string;

    /**
     * @param string|null $activeTo
     * @return $this
     */
    public function setActiveTo(?string $activeTo): self;

    /**
     * 301 or 302 while the page is outside its campaign window, null to show not found.
     *
     * @return int|null
     */
    public function getWindowRedirectType(): ?int;

    /**
     * @param int|null $type
     * @return $this
     */
    public function setWindowRedirectType(?int $type): self;

    /**
     * `cms_page:<id>` or `category:<id>`.
     *
     * @return string|null
     */
    public function getWindowRedirectTarget(): ?string;

    /**
     * @param string|null $target
     * @return $this
     */
    public function setWindowRedirectTarget(?string $target): self;

    /**
     * @return string|null
     */
    public function getCreatedAt(): ?string;

    /**
     * Accepted so a read body can be sent back unchanged. The stored timestamp is never replaced.
     *
     * @param string|null $createdAt
     * @return $this
     */
    public function setCreatedAt(?string $createdAt): self;

    /**
     * @return string|null
     */
    public function getUpdatedAt(): ?string;

    /**
     * Accepted so a read body can be sent back unchanged. The stored timestamp is never replaced.
     *
     * @param string|null $updatedAt
     * @return $this
     */
    public function setUpdatedAt(?string $updatedAt): self;

    /**
     * @return int[]
     */
    public function getStoreIds(): array;

    /**
     * @param int[] $storeIds
     * @return $this
     */
    public function setStoreIds(array $storeIds): self;

    /**
     * Landing pages this page lists, in the order the merchant put them. A page with any is a hub.
     *
     * @return int[]
     */
    public function getHubPageIds(): array;

    /**
     * @param int[] $hubPageIds
     * @return $this
     */
    public function setHubPageIds(array $hubPageIds): self;

    /**
     * URL key per concrete store view. A store view missing here uses getUrlKey().
     *
     * @return \Nebula\LandingPage\Api\V1\Data\StoreUrlKeyInterface[]
     */
    public function getStoreUrlKeys(): array;

    /**
     * Replaces every store view's own key; a view left out follows getUrlKey().
     *
     * @param \Nebula\LandingPage\Api\V1\Data\StoreUrlKeyInterface[] $storeUrlKeys
     * @return $this
     */
    public function setStoreUrlKeys(array $storeUrlKeys): self;

    /**
     * The same keys as getStoreUrlKeys(), keyed by store id. Not a getter, so the web API leaves it out.
     *
     * @return array<int, string>
     */
    public function storeUrlKeyMap(): array;

    /**
     * @param array<int|string, string> $storeUrlKeys keyed by store id
     * @return $this
     */
    public function replaceStoreUrlKeyMap(array $storeUrlKeys): self;
}
