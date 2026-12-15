<?php

declare(strict_types=1);

namespace Nebula\Theme\Plugin\Customer\Group;

use Magento\Customer\Api\Data\GroupInterface;
use Magento\Customer\Api\GroupRepositoryInterface;
use Nebula\Theme\Model\Customer\Group\LastSavedGroup;

/**
 * Notes the id of every customer group saved in this admin request.
 *
 * Half of {@see SaveAndContinueStaysOnTheRecord}, which needs to know WHICH
 * record was saved and cannot find out from the controller: core's
 * `Group\Save` discards the entity the repository hands back, and the request
 * carries an `id` only when editing.
 *
 * Registered in the adminhtml area only. A group saved by a webapi call or by
 * setup data has no redirect to correct and no business being observed here.
 */
class RecordLastSavedGroup
{
    public function __construct(
        private readonly LastSavedGroup $lastSavedGroup
    ) {
    }

    /**
     * @param \Magento\Customer\Api\GroupRepositoryInterface $subject
     * @param \Magento\Customer\Api\Data\GroupInterface $result
     * @return \Magento\Customer\Api\Data\GroupInterface
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function afterSave(
        GroupRepositoryInterface $subject,
        GroupInterface $result
    ): GroupInterface {
        $this->lastSavedGroup->remember($result->getId() === null ? null : (int) $result->getId());

        return $result;
    }
}
