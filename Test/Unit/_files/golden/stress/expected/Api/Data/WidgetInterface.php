<?php

declare(strict_types=1);

namespace Vendor\Module\Api\Data;

interface WidgetInterface
{
    public const WIDGET_ID = 'widget_id';
    public const QUANTITY = 'quantity';
    public const SMALL_NUMBER = 'small_number';
    public const BIG_NUMBER = 'big_number';
    public const TINY_FLAG = 'tiny_flag';
    public const IS_ENABLED = 'is_enabled';
    public const PRICE_DECIMAL = 'price_decimal';
    public const RATING_FLOAT = 'rating_float';
    public const WEIGHT_DOUBLE = 'weight_double';
    public const CODE = 'code';
    public const SHORT_CODE = 'short_code';
    public const SUMMARY = 'summary';
    public const BODY = 'body';
    public const NOTES = 'notes';
    public const METADATA = 'metadata';
    public const ATTACHMENT = 'attachment';
    public const ATTACHMENT_MEDIUM = 'attachment_medium';
    public const ATTACHMENT_LONG = 'attachment_long';
    public const TOKEN = 'token';
    public const SCHEDULED_DATE = 'scheduled_date';
    public const STARTS_AT = 'starts_at';
    public const PUBLISHED_AT = 'published_at';
    public const TOUCHED_AT = 'touched_at';
    public const STORE_ID = 'store_id';
    public const DATA = 'data';


    public function getWidgetId(): ?int;

    public function setWidgetId(int $widgetId): self;

    public function getQuantity(): ?int;

    public function setQuantity(int $quantity): self;

    public function getSmallNumber(): ?int;

    public function setSmallNumber(?int $smallNumber): self;

    public function getBigNumber(): ?int;

    public function setBigNumber(?int $bigNumber): self;

    public function getTinyFlag(): ?int;

    public function setTinyFlag(?int $tinyFlag): self;

    public function getIsEnabled(): ?bool;

    public function setIsEnabled(bool $isEnabled): self;

    public function getPriceDecimal(): ?string;

    public function setPriceDecimal(?string $priceDecimal): self;

    public function getRatingFloat(): ?float;

    public function setRatingFloat(?float $ratingFloat): self;

    public function getWeightDouble(): ?float;

    public function setWeightDouble(?float $weightDouble): self;

    public function getCode(): ?string;

    public function setCode(?string $code): self;

    public function getShortCode(): ?string;

    public function setShortCode(?string $shortCode): self;

    public function getSummary(): ?string;

    public function setSummary(?string $summary): self;

    public function getBody(): ?string;

    public function setBody(?string $body): self;

    public function getNotes(): ?string;

    public function setNotes(?string $notes): self;

    public function getMetadata(): ?string;

    public function setMetadata(?string $metadata): self;

    public function getAttachment(): ?string;

    public function setAttachment(?string $attachment): self;

    public function getAttachmentMedium(): ?string;

    public function setAttachmentMedium(?string $attachmentMedium): self;

    public function getAttachmentLong(): ?string;

    public function setAttachmentLong(?string $attachmentLong): self;

    public function getToken(): ?string;

    public function setToken(?string $token): self;

    public function getScheduledDate(): ?string;

    public function setScheduledDate(?string $scheduledDate): self;

    public function getStartsAt(): ?string;

    public function setStartsAt(?string $startsAt): self;

    public function getPublishedAt(): ?string;

    public function setPublishedAt(?string $publishedAt): self;

    public function getTouchedAt(): ?string;

    public function setTouchedAt(string $touchedAt): self;

    public function getStoreId(): ?int;

    public function setStoreId(int $storeId): self;
}
