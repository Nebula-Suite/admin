<?php

declare(strict_types=1);

namespace Vendor\Module\Model;

use Magento\Framework\Model\AbstractModel;
use Vendor\Module\Api\Data\WidgetInterface;
use Vendor\Module\Model\ResourceModel\Widget as WidgetResource;

class Widget extends AbstractModel implements WidgetInterface
{
    protected function _construct(): void
    {
        $this->_init(WidgetResource::class);
    }

    public function getWidgetId(): ?int
    {
        $value = $this->getData(self::WIDGET_ID);
        return $value === null ? null : (int) $value;
    }

    public function setWidgetId(int $widgetId): self
    {
        return $this->setData(self::WIDGET_ID, $widgetId);
    }

    public function getQuantity(): ?int
    {
        $value = $this->getData(self::QUANTITY);
        return $value === null ? null : (int) $value;
    }

    public function setQuantity(int $quantity): self
    {
        return $this->setData(self::QUANTITY, $quantity);
    }

    public function getSmallNumber(): ?int
    {
        $value = $this->getData(self::SMALL_NUMBER);
        return $value === null ? null : (int) $value;
    }

    public function setSmallNumber(?int $smallNumber): self
    {
        return $this->setData(self::SMALL_NUMBER, $smallNumber);
    }

    public function getBigNumber(): ?int
    {
        $value = $this->getData(self::BIG_NUMBER);
        return $value === null ? null : (int) $value;
    }

    public function setBigNumber(?int $bigNumber): self
    {
        return $this->setData(self::BIG_NUMBER, $bigNumber);
    }

    public function getTinyFlag(): ?int
    {
        $value = $this->getData(self::TINY_FLAG);
        return $value === null ? null : (int) $value;
    }

    public function setTinyFlag(?int $tinyFlag): self
    {
        return $this->setData(self::TINY_FLAG, $tinyFlag);
    }

    public function getIsEnabled(): ?bool
    {
        $value = $this->getData(self::IS_ENABLED);
        return $value === null ? null : (bool) $value;
    }

    public function setIsEnabled(bool $isEnabled): self
    {
        return $this->setData(self::IS_ENABLED, $isEnabled);
    }

    public function getPriceDecimal(): ?string
    {
        $value = $this->getData(self::PRICE_DECIMAL);
        return $value === null ? null : (string) $value;
    }

    public function setPriceDecimal(?string $priceDecimal): self
    {
        return $this->setData(self::PRICE_DECIMAL, $priceDecimal);
    }

    public function getRatingFloat(): ?float
    {
        $value = $this->getData(self::RATING_FLOAT);
        return $value === null ? null : (float) $value;
    }

    public function setRatingFloat(?float $ratingFloat): self
    {
        return $this->setData(self::RATING_FLOAT, $ratingFloat);
    }

    public function getWeightDouble(): ?float
    {
        $value = $this->getData(self::WEIGHT_DOUBLE);
        return $value === null ? null : (float) $value;
    }

    public function setWeightDouble(?float $weightDouble): self
    {
        return $this->setData(self::WEIGHT_DOUBLE, $weightDouble);
    }

    public function getCode(): ?string
    {
        $value = $this->getData(self::CODE);
        return $value === null ? null : (string) $value;
    }

    public function setCode(?string $code): self
    {
        return $this->setData(self::CODE, $code);
    }

    public function getShortCode(): ?string
    {
        $value = $this->getData(self::SHORT_CODE);
        return $value === null ? null : (string) $value;
    }

    public function setShortCode(?string $shortCode): self
    {
        return $this->setData(self::SHORT_CODE, $shortCode);
    }

    public function getSummary(): ?string
    {
        $value = $this->getData(self::SUMMARY);
        return $value === null ? null : (string) $value;
    }

    public function setSummary(?string $summary): self
    {
        return $this->setData(self::SUMMARY, $summary);
    }

    public function getBody(): ?string
    {
        $value = $this->getData(self::BODY);
        return $value === null ? null : (string) $value;
    }

    public function setBody(?string $body): self
    {
        return $this->setData(self::BODY, $body);
    }

    public function getNotes(): ?string
    {
        $value = $this->getData(self::NOTES);
        return $value === null ? null : (string) $value;
    }

    public function setNotes(?string $notes): self
    {
        return $this->setData(self::NOTES, $notes);
    }

    public function getMetadata(): ?string
    {
        $value = $this->getData(self::METADATA);
        return $value === null ? null : (string) $value;
    }

    public function setMetadata(?string $metadata): self
    {
        return $this->setData(self::METADATA, $metadata);
    }

    public function getAttachment(): ?string
    {
        $value = $this->getData(self::ATTACHMENT);
        return $value === null ? null : (string) $value;
    }

    public function setAttachment(?string $attachment): self
    {
        return $this->setData(self::ATTACHMENT, $attachment);
    }

    public function getAttachmentMedium(): ?string
    {
        $value = $this->getData(self::ATTACHMENT_MEDIUM);
        return $value === null ? null : (string) $value;
    }

    public function setAttachmentMedium(?string $attachmentMedium): self
    {
        return $this->setData(self::ATTACHMENT_MEDIUM, $attachmentMedium);
    }

    public function getAttachmentLong(): ?string
    {
        $value = $this->getData(self::ATTACHMENT_LONG);
        return $value === null ? null : (string) $value;
    }

    public function setAttachmentLong(?string $attachmentLong): self
    {
        return $this->setData(self::ATTACHMENT_LONG, $attachmentLong);
    }

    public function getToken(): ?string
    {
        $value = $this->getData(self::TOKEN);
        return $value === null ? null : (string) $value;
    }

    public function setToken(?string $token): self
    {
        return $this->setData(self::TOKEN, $token);
    }

    public function getScheduledDate(): ?string
    {
        $value = $this->getData(self::SCHEDULED_DATE);
        return $value === null ? null : (string) $value;
    }

    public function setScheduledDate(?string $scheduledDate): self
    {
        return $this->setData(self::SCHEDULED_DATE, $scheduledDate);
    }

    public function getStartsAt(): ?string
    {
        $value = $this->getData(self::STARTS_AT);
        return $value === null ? null : (string) $value;
    }

    public function setStartsAt(?string $startsAt): self
    {
        return $this->setData(self::STARTS_AT, $startsAt);
    }

    public function getPublishedAt(): ?string
    {
        $value = $this->getData(self::PUBLISHED_AT);
        return $value === null ? null : (string) $value;
    }

    public function setPublishedAt(?string $publishedAt): self
    {
        return $this->setData(self::PUBLISHED_AT, $publishedAt);
    }

    public function getTouchedAt(): ?string
    {
        $value = $this->getData(self::TOUCHED_AT);
        return $value === null ? null : (string) $value;
    }

    public function setTouchedAt(string $touchedAt): self
    {
        return $this->setData(self::TOUCHED_AT, $touchedAt);
    }

    public function getStoreId(): ?int
    {
        $value = $this->getData(self::STORE_ID);
        return $value === null ? null : (int) $value;
    }

    public function setStoreId(int $storeId): self
    {
        return $this->setData(self::STORE_ID, $storeId);
    }
}
