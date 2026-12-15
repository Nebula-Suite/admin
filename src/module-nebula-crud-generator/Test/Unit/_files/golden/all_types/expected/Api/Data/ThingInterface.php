<?php

declare(strict_types=1);

namespace Vendor\Module\Api\Data;

interface ThingInterface
{
    public const THING_ID = 'thing_id';
    public const QUANTITY = 'quantity';
    public const SMALL_NUMBER = 'small_number';
    public const BIG_NUMBER = 'big_number';
    public const PRIORITY_LEVEL = 'priority_level';
    public const ACTIVE = 'active';
    public const PRICE = 'price';
    public const RATING = 'rating';
    public const WEIGHT = 'weight';
    public const REFERENCE_CODE = 'reference_code';
    public const SUMMARY = 'summary';
    public const BODY = 'body';
    public const NOTES = 'notes';
    public const METADATA = 'metadata';
    public const ATTACHMENT = 'attachment';
    public const TOKEN = 'token';
    public const SCHEDULED_DATE = 'scheduled_date';
    public const STARTS_AT = 'starts_at';
    public const PUBLISHED_AT = 'published_at';


    public function getThingId(): ?int;

    public function setThingId(int $thingId): self;

    public function getQuantity(): ?int;

    public function setQuantity(int $quantity): self;

    public function getSmallNumber(): ?int;

    public function setSmallNumber(?int $smallNumber): self;

    public function getBigNumber(): ?int;

    public function setBigNumber(?int $bigNumber): self;

    public function getPriorityLevel(): ?int;

    public function setPriorityLevel(?int $priorityLevel): self;

    public function getActive(): ?bool;

    public function setActive(bool $active): self;

    public function getPrice(): ?string;

    public function setPrice(?string $price): self;

    public function getRating(): ?float;

    public function setRating(?float $rating): self;

    public function getWeight(): ?float;

    public function setWeight(?float $weight): self;

    public function getReferenceCode(): ?string;

    public function setReferenceCode(?string $referenceCode): self;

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

    public function getToken(): ?string;

    public function setToken(?string $token): self;

    public function getScheduledDate(): ?string;

    public function setScheduledDate(?string $scheduledDate): self;

    public function getStartsAt(): ?string;

    public function setStartsAt(?string $startsAt): self;

    public function getPublishedAt(): ?string;

    public function setPublishedAt(?string $publishedAt): self;
}
