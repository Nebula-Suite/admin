<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Plugin;

use Nebula\LandingPage\Api\V1\Data\LandingPageInterface;
use Nebula\LandingPage\Api\V1\LandingPageRepositoryInterface;
use Nebula\LandingPage\Model\StoreUrlKey;
use Nebula\LandingPage\Model\UrlRewrite\RewriteSync;

/**
 * A saved page routes, a deleted page stops routing.
 *
 * A plugin rather than a call inside the repository, so the routing concern stays separable and
 * Pro can extend it without editing the free repository.
 */
class SyncUrlRewriteOnSave
{
    public function __construct(
        private readonly RewriteSync $rewriteSync,
        private readonly StoreUrlKey $storeUrlKey
    ) {
    }

    /**
     * Refuse a colliding URL key before the entity row is written.
     *
     * afterSave alone is too late: the row is committed by the time the rewrite is built, so a
     * collision threw with the new url_key already persisted and the old rewrites already gone.
     * The admin was told to pick another one and the page had meanwhile stopped resolving.
     *
     * The per view keys are settled first, because they are what the check and the rewrites read.
     *
     * @return array{0: LandingPageInterface}
     */
    public function beforeSave(
        LandingPageRepositoryInterface $subject,
        LandingPageInterface $page
    ): array {
        $this->storeUrlKey->fill($page);
        $this->rewriteSync->assertSyncable($page);

        return [$page];
    }

    public function afterSave(
        LandingPageRepositoryInterface $subject,
        LandingPageInterface $result
    ): LandingPageInterface {
        $this->rewriteSync->sync($result);

        return $result;
    }

    public function beforeDelete(
        LandingPageRepositoryInterface $subject,
        LandingPageInterface $page
    ): array {
        $this->rewriteSync->remove((int) $page->getPageId());

        return [$page];
    }
}
