<?php

declare(strict_types=1);

namespace Nebula\ProductLabel\Api\V1\Data;

use Magento\Framework\Api\ExtensibleDataInterface;

/**
 * One product label. Store views, customer groups and manually assigned products travel with the
 * entity as lists of ids: store [0] means every store view, an empty group list every group.
 *
 * The product list only matters for a label whose source is manual; the other sources decide per
 * product from what the product card already carries.
 */
interface LabelInterface extends ExtensibleDataInterface
{
    public const LABEL_ID = 'label_id';
    public const NAME = 'name';
    public const IS_ACTIVE = 'is_active';
    public const TYPE = 'type';
    public const TEXT = 'text';
    public const IMAGE = 'image';
    public const TONE = 'tone';
    public const SHAPE = 'shape';
    public const POSITION = 'position';
    public const SURFACES = 'surfaces';
    public const PRIORITY = 'priority';
    public const ACTIVE_FROM = 'active_from';
    public const ACTIVE_TO = 'active_to';
    public const SOURCE = 'source';
    public const SALE_MIN_PERCENT = 'sale_min_percent';
    public const CREATED_AT = 'created_at';
    public const UPDATED_AT = 'updated_at';
    public const STORE_IDS = 'store_ids';
    public const CUSTOMER_GROUP_IDS = 'customer_group_ids';
    public const PRODUCT_IDS = 'product_ids';

    public const TYPE_TEXT = 'text';
    public const TYPE_IMAGE = 'image';
    public const TYPES = [self::TYPE_TEXT, self::TYPE_IMAGE];

    public const SHAPE_PILL = 'pill';
    public const SHAPE_SQUARE = 'square';
    public const SHAPE_CIRCLE = 'circle';
    public const SHAPES = [self::SHAPE_PILL, self::SHAPE_SQUARE, self::SHAPE_CIRCLE];

    /** The corner names are the NFT card's, so a label's position passes through unchanged. */
    public const POSITION_TOP_START = 'top-start';
    public const POSITION_TOP_END = 'top-end';
    public const POSITION_BOTTOM_START = 'bottom-start';
    public const POSITION_BOTTOM_END = 'bottom-end';
    /** The corners free registers in Model\PositionPool; a module may register more there. */
    public const POSITIONS = [
        self::POSITION_TOP_START,
        self::POSITION_TOP_END,
        self::POSITION_BOTTOM_START,
        self::POSITION_BOTTOM_END,
    ];

    /** Positions beside the product text rather than over its image, as the NFT card names them. */
    public const POSITION_NEAR_NAME = 'near-name';
    public const POSITION_NEAR_PRICE = 'near-price';
    public const TEXT_POSITIONS = [self::POSITION_NEAR_NAME, self::POSITION_NEAR_PRICE];

    public const SURFACE_LISTING = 'listing';
    public const SURFACE_PDP = 'pdp';
    public const SURFACE_CART = 'cart';
    public const SURFACE_MINICART = 'minicart';
    public const SURFACE_CHECKOUT = 'checkout';
    public const SURFACES_ALL = [
        self::SURFACE_LISTING,
        self::SURFACE_PDP,
        self::SURFACE_CART,
        self::SURFACE_MINICART,
        self::SURFACE_CHECKOUT,
    ];

    public const SOURCE_MANUAL = 'manual';
    public const SOURCE_NEW = 'new';
    public const SOURCE_SALE = 'sale';
    public const SOURCE_OUT_OF_STOCK = 'out_of_stock';
    public const SOURCES = [self::SOURCE_MANUAL, self::SOURCE_NEW, self::SOURCE_SALE, self::SOURCE_OUT_OF_STOCK];

    /** Cache tag of the active label list the storefront reads. */
    public const CACHE_TAG = 'nebula_product_label';

    /**
     * @return int|null
     */
    public function getLabelId(): ?int;

    /**
     * @param int $labelId
     * @return $this
     */
    public function setLabelId(int $labelId): self;

    /**
     * @return string|null
     */
    public function getName(): ?string;

    /**
     * @param string $name
     * @return $this
     */
    public function setName(string $name): self;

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
     * @return string
     */
    public function getType(): string;

    /**
     * @param string $type
     * @return $this
     */
    public function setType(string $type): self;

    /**
     * @return string|null
     */
    public function getText(): ?string;

    /**
     * @param string|null $text
     * @return $this
     */
    public function setText(?string $text): self;

    /**
     * @return string|null
     */
    public function getImage(): ?string;

    /**
     * @param string|null $image
     * @return $this
     */
    public function setImage(?string $image): self;

    /**
     * One of the Model\Tone names.
     *
     * @return string
     */
    public function getTone(): string;

    /**
     * @param string $tone
     * @return $this
     */
    public function setTone(string $tone): self;

    /**
     * @return string
     */
    public function getShape(): string;

    /**
     * @param string $shape
     * @return $this
     */
    public function setShape(string $shape): self;

    /**
     * @return string
     */
    public function getPosition(): string;

    /**
     * @param string $position
     * @return $this
     */
    public function setPosition(string $position): self;

    /**
     * @return string[]
     */
    public function getSurfaces(): array;

    /**
     * @param string[] $surfaces
     * @return $this
     */
    public function setSurfaces(array $surfaces): self;

    /**
     * @return int
     */
    public function getPriority(): int;

    /**
     * @param int $priority
     * @return $this
     */
    public function setPriority(int $priority): self;

    /**
     * @return string|null
     */
    public function getActiveFrom(): ?string;

    /**
     * @param string|null $activeFrom UTC
     * @return $this
     */
    public function setActiveFrom(?string $activeFrom): self;

    /**
     * @return string|null
     */
    public function getActiveTo(): ?string;

    /**
     * @param string|null $activeTo UTC
     * @return $this
     */
    public function setActiveTo(?string $activeTo): self;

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
     * @return int
     */
    public function getSaleMinPercent(): int;

    /**
     * @param int $percent
     * @return $this
     */
    public function setSaleMinPercent(int $percent): self;

    /**
     * @return string|null
     */
    public function getCreatedAt(): ?string;

    /**
     * @return string|null
     */
    public function getUpdatedAt(): ?string;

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
     * @return int[]
     */
    public function getCustomerGroupIds(): array;

    /**
     * @param int[] $groupIds
     * @return $this
     */
    public function setCustomerGroupIds(array $groupIds): self;

    /**
     * @return int[]
     */
    public function getProductIds(): array;

    /**
     * @param int[] $productIds
     * @return $this
     */
    public function setProductIds(array $productIds): self;

    /**
     * Whether the label decides per product by itself rather than from its product list.
     *
     * @return bool
     */
    public function isAutomatic(): bool;
}
