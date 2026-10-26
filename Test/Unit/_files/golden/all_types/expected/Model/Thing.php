<?php

declare(strict_types=1);

namespace Vendor\Module\Model;

use Magento\Framework\Model\AbstractModel;
use Vendor\Module\Api\Data\ThingInterface;
use Vendor\Module\Model\ResourceModel\Thing as ThingResource;

class Thing extends AbstractModel implements ThingInterface
{
    protected function _construct(): void
    {
        $this->_init(ThingResource::class);
    }

    public function getThingId(): ?int
    {
        $value = $this->getData(self::THING_ID);
        return $value === null ? null : (int) $value;
    }

    public function setThingId(int $thingId): self
    {
        return $this->setData(self::THING_ID, $thingId);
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

    public function getPriorityLevel(): ?int
    {
        $value = $this->getData(self::PRIORITY_LEVEL);
        return $value === null ? null : (int) $value;
    }

    public function setPriorityLevel(?int $priorityLevel): self
    {
        return $this->setData(self::PRIORITY_LEVEL, $priorityLevel);
    }

    public function getActive(): ?bool
    {
        $value = $this->getData(self::ACTIVE);
        return $value === null ? null : (bool) $value;
    }

    public function setActive(bool $active): self
    {
        return $this->setData(self::ACTIVE, $active);
    }

    public function getPrice(): ?string
    {
        $value = $this->getData(self::PRICE);
        return $value === null ? null : (string) $value;
    }

    public function setPrice(?string $price): self
    {
        return $this->setData(self::PRICE, $price);
    }

    public function getRating(): ?float
    {
        $value = $this->getData(self::RATING);
        return $value === null ? null : (float) $value;
    }

    public function setRating(?float $rating): self
    {
        return $this->setData(self::RATING, $rating);
    }

    public function getWeight(): ?float
    {
        $value = $this->getData(self::WEIGHT);
        return $value === null ? null : (float) $value;
    }

    public function setWeight(?float $weight): self
    {
        return $this->setData(self::WEIGHT, $weight);
    }

    public function getReferenceCode(): ?string
    {
        $value = $this->getData(self::REFERENCE_CODE);
        return $value === null ? null : (string) $value;
    }

    public function setReferenceCode(?string $referenceCode): self
    {
        return $this->setData(self::REFERENCE_CODE, $referenceCode);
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
}
