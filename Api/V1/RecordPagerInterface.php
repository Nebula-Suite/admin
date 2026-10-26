<?php

declare(strict_types=1);

namespace Nebula\Form\Api\V1;

/**
 * Supplies the previous/next record id relative to the one being edited, for the
 * generic NebulaForm record pager (Prev / Save & Previous / Save & Next / Next).
 *
 * Implementations decide what "previous/next" means — typically the order of the
 * grid the user came from (Magento stores that order in the session, e.g.
 * `Review\Helper\Action\Pager` keyed by a storage id). A form opts in via
 * `settings.pager.provider` (a RecordPagerRegistry alias); everything else
 * (button rendering, save-and-next wiring) is generic.
 */
interface RecordPagerInterface
{
    /**
     * Previous record id, or null when the current one is first / unknown.
     */
    public function getPrevId(string $currentId): ?string;

    /**
     * Next record id, or null when the current one is last / unknown.
     */
    public function getNextId(string $currentId): ?string;
}
