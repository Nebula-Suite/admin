<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Api\V1\Data;

/**
 * A landing page's own URL key in one store view.
 */
interface StoreUrlKeyInterface
{
    public const STORE_ID = 'store_id';
    public const URL_KEY = 'url_key';

    /**
     * @return int
     */
    public function getStoreId(): int;

    /**
     * @param int $storeId
     * @return $this
     */
    public function setStoreId(int $storeId): self;

    /**
     * @return string
     */
    public function getUrlKey(): string;

    /**
     * @param string $urlKey
     * @return $this
     */
    public function setUrlKey(string $urlKey): self;
}
