<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Model;

use Magento\Framework\DataObject\IdentityInterface;
use Magento\Framework\Model\AbstractModel;
use Nebula\LandingPage\Api\V1\Data\LandingPageInterface;
use Nebula\LandingPage\Api\V1\Data\StoreUrlKeyInterface;
use Nebula\LandingPage\Model\Data\StoreUrlKey;
use Nebula\LandingPage\Model\ResourceModel\LandingPage as LandingPageResource;

class LandingPage extends AbstractModel implements LandingPageInterface, IdentityInterface
{
    protected function _construct(): void
    {
        $this->_init(LandingPageResource::class);
    }

    /**
     * The tag a save has to purge from the full page cache.
     *
     * model_save_commit_after reads this, so without it a saved page kept serving its previous
     * HTML until something else flushed. The storefront block emits the same tag for the page it
     * renders and, on a hub, for every page the hub lists, so one edit refreshes the page and
     * every hub that names it.
     *
     * @return string[]
     */
    public function getIdentities(): array
    {
        $pageId = (int) $this->getId();

        if ($pageId <= 0) {
            return [];
        }

        // A page cached before this hub listed it carries no tag of the hub, yet its breadcrumb changes.
        return array_map(
            static fn (int $id): string => self::CACHE_TAG . '_' . $id,
            [$pageId, ...$this->getHubPageIds()]
        );
    }

    public function getPageId(): ?int
    {
        $value = $this->getData(self::PAGE_ID);
        return $value === null ? null : (int) $value;
    }

    public function setPageId(int $pageId): self
    {
        return $this->setData(self::PAGE_ID, $pageId);
    }

    public function getTitle(): ?string
    {
        $value = $this->getData(self::TITLE);
        return $value === null ? null : (string) $value;
    }

    public function setTitle(string $title): self
    {
        return $this->setData(self::TITLE, $title);
    }

    public function getHeading(): ?string
    {
        $value = $this->getData(self::HEADING);
        return $value === null ? null : (string) $value;
    }

    public function setHeading(?string $heading): self
    {
        return $this->setData(self::HEADING, $heading);
    }

    public function getUrlKey(): ?string
    {
        $value = $this->getData(self::URL_KEY);
        return $value === null ? null : (string) $value;
    }

    public function setUrlKey(string $urlKey): self
    {
        return $this->setData(self::URL_KEY, $urlKey);
    }

    public function getIsActive(): bool
    {
        return (bool) $this->getData(self::IS_ACTIVE);
    }

    public function setIsActive(bool $isActive): self
    {
        return $this->setData(self::IS_ACTIVE, $isActive ? 1 : 0);
    }

    public function getContent(): ?string
    {
        $value = $this->getData(self::CONTENT);
        return $value === null ? null : (string) $value;
    }

    public function setContent(?string $content): self
    {
        return $this->setData(self::CONTENT, $content);
    }

    public function getLayout(): ?string
    {
        $value = $this->getData(self::LAYOUT);
        return $value === null ? null : (string) $value;
    }

    public function setLayout(string $layout): self
    {
        return $this->setData(self::LAYOUT, $layout);
    }

    /**
     * Give a new page the filter-ready layout when nothing chose one.
     *
     * Done here rather than as a db_schema default so Pro-generated and scripted pages get it
     * without a setup:upgrade. An explicit layout, and every existing page, is kept as saved.
     *
     * @return $this
     */
    public function beforeSave()
    {
        if ($this->isObjectNew() && (string) $this->getData(self::LAYOUT) === '') {
            $this->setLayout(self::LAYOUT_DEFAULT);
        }

        return parent::beforeSave();
    }

    public function getDisplayMode(): string
    {
        return (string) ($this->getData(self::DISPLAY_MODE) ?? self::DISPLAY_MODE_BOTH);
    }

    public function setDisplayMode(string $displayMode): self
    {
        return $this->setData(self::DISPLAY_MODE, $displayMode);
    }

    public function getSkuList(): ?string
    {
        $value = $this->getData(self::SKU_LIST);
        return $value === null ? null : (string) $value;
    }

    public function setSkuList(?string $skuList): self
    {
        return $this->setData(self::SKU_LIST, $skuList);
    }

    public function getHubTitle(): ?string
    {
        $value = $this->getData(self::HUB_TITLE);
        return $value === null ? null : (string) $value;
    }

    public function setHubTitle(?string $hubTitle): self
    {
        return $this->setData(self::HUB_TITLE, $hubTitle);
    }

    public function getRobots(): string
    {
        return (string) ($this->getData(self::ROBOTS) ?? 'INDEX,FOLLOW');
    }

    public function setRobots(string $robots): self
    {
        return $this->setData(self::ROBOTS, $robots);
    }

    public function getCanonicalMode(): string
    {
        return (string) ($this->getData(self::CANONICAL_MODE) ?? self::CANONICAL_SELF);
    }

    public function setCanonicalMode(string $canonicalMode): self
    {
        return $this->setData(self::CANONICAL_MODE, $canonicalMode);
    }

    public function getCanonicalUrl(): ?string
    {
        $value = $this->getData(self::CANONICAL_URL);
        return $value === null ? null : (string) $value;
    }

    public function setCanonicalUrl(?string $canonicalUrl): self
    {
        return $this->setData(self::CANONICAL_URL, $canonicalUrl);
    }

    public function getMetaTitle(): ?string
    {
        $value = $this->getData(self::META_TITLE);
        return $value === null ? null : (string) $value;
    }

    public function setMetaTitle(?string $metaTitle): self
    {
        return $this->setData(self::META_TITLE, $metaTitle);
    }

    public function getMetaDescription(): ?string
    {
        $value = $this->getData(self::META_DESCRIPTION);
        return $value === null ? null : (string) $value;
    }

    public function setMetaDescription(?string $metaDescription): self
    {
        return $this->setData(self::META_DESCRIPTION, $metaDescription);
    }

    public function getMetaKeywords(): ?string
    {
        $value = $this->getData(self::META_KEYWORDS);
        return $value === null ? null : (string) $value;
    }

    public function setMetaKeywords(?string $metaKeywords): self
    {
        return $this->setData(self::META_KEYWORDS, $metaKeywords);
    }

    public function getOgImage(): ?string
    {
        $value = $this->getData(self::OG_IMAGE);
        return $value === null || $value === '' ? null : (string) $value;
    }

    public function setOgImage(?string $ogImage): self
    {
        return $this->setData(self::OG_IMAGE, $ogImage);
    }

    public function getSource(): string
    {
        return (string) ($this->getData(self::SOURCE) ?? self::SOURCE_MANUAL);
    }

    public function setSource(string $source): self
    {
        return $this->setData(self::SOURCE, $source);
    }

    public function getActiveFrom(): ?string
    {
        $value = $this->getData(self::ACTIVE_FROM);
        return $value === null ? null : (string) $value;
    }

    public function setActiveFrom(?string $activeFrom): self
    {
        return $this->setData(self::ACTIVE_FROM, $activeFrom);
    }

    public function getActiveTo(): ?string
    {
        $value = $this->getData(self::ACTIVE_TO);
        return $value === null ? null : (string) $value;
    }

    public function setActiveTo(?string $activeTo): self
    {
        return $this->setData(self::ACTIVE_TO, $activeTo);
    }

    public function getWindowRedirectType(): ?int
    {
        $value = $this->getData(self::WINDOW_REDIRECT_TYPE);
        return $value === null || $value === '' ? null : (int) $value;
    }

    public function setWindowRedirectType(?int $type): self
    {
        return $this->setData(self::WINDOW_REDIRECT_TYPE, $type);
    }

    public function getWindowRedirectTarget(): ?string
    {
        $value = $this->getData(self::WINDOW_REDIRECT_TARGET);
        return $value === null || $value === '' ? null : (string) $value;
    }

    public function setWindowRedirectTarget(?string $target): self
    {
        return $this->setData(self::WINDOW_REDIRECT_TARGET, $target);
    }

    public function getCreatedAt(): ?string
    {
        $value = $this->getData(self::CREATED_AT);
        return $value === null ? null : (string) $value;
    }

    public function setCreatedAt(?string $createdAt): self
    {
        return $this->setData(self::CREATED_AT, $createdAt);
    }

    public function getUpdatedAt(): ?string
    {
        $value = $this->getData(self::UPDATED_AT);
        return $value === null ? null : (string) $value;
    }

    public function setUpdatedAt(?string $updatedAt): self
    {
        return $this->setData(self::UPDATED_AT, $updatedAt);
    }

    public function getStoreIds(): array
    {
        $value = $this->getData(self::STORE_IDS);
        if ($value === null) {
            return [];
        }

        return array_map('intval', is_array($value) ? $value : [$value]);
    }

    public function setStoreIds(array $storeIds): self
    {
        return $this->setData(self::STORE_IDS, array_values(array_unique(array_map('intval', $storeIds))));
    }

    /**
     * @return int[]
     */
    public function getHubPageIds(): array
    {
        $value = $this->getData(self::HUB_PAGE_IDS);
        if ($value === null) {
            return [];
        }

        return array_map('intval', is_array($value) ? $value : [$value]);
    }

    /**
     * Order is the merchant's, so it survives here. A page may not list itself: the link would
     * point at the page the shopper is already reading, and the row is one the foreign key
     * cannot refuse.
     *
     * @param int[] $hubPageIds
     */
    public function setHubPageIds(array $hubPageIds): self
    {
        $self = (int) $this->getId();

        $ids = array_values(array_unique(array_filter(
            array_map('intval', $hubPageIds),
            static fn (int $id): bool => $id > 0 && $id !== $self
        )));

        return $this->setData(self::HUB_PAGE_IDS, $ids);
    }

    /**
     * @return StoreUrlKeyInterface[]
     */
    public function getStoreUrlKeys(): array
    {
        $keys = [];
        foreach ($this->storeUrlKeyMap() as $storeId => $urlKey) {
            $keys[] = (new StoreUrlKey())->setStoreId($storeId)->setUrlKey($urlKey);
        }

        return $keys;
    }

    /**
     * @param StoreUrlKeyInterface[] $storeUrlKeys
     */
    public function setStoreUrlKeys(array $storeUrlKeys): self
    {
        $map = [];
        foreach ($storeUrlKeys as $storeUrlKey) {
            $map[$storeUrlKey->getStoreId()] = $storeUrlKey->getUrlKey();
        }

        return $this->replaceStoreUrlKeyMap($map);
    }

    /**
     * @return array<int, string>
     */
    public function storeUrlKeyMap(): array
    {
        $value = $this->getData(self::STORE_URL_KEYS);

        return is_array($value) ? $value : [];
    }

    /**
     * Store 0 and empty keys are dropped: a row exists only for a store view a shopper can visit,
     * and an empty key would shadow the default rather than fall back to it.
     *
     * @param array<int|string, string> $storeUrlKeys
     */
    public function replaceStoreUrlKeyMap(array $storeUrlKeys): self
    {
        $keys = [];
        foreach ($storeUrlKeys as $storeId => $urlKey) {
            $urlKey = (string) $urlKey;
            if ((int) $storeId > 0 && $urlKey !== '') {
                $keys[(int) $storeId] = $urlKey;
            }
        }

        return $this->setData(self::STORE_URL_KEYS, $keys);
    }
}
