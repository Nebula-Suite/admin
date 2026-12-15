<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Customer\Group;

/**
 * The id of the customer group saved during this request, if one was.
 *
 * Exists because `Magento\Customer\Controller\Adminhtml\Group\Save` throws the
 * saved entity away: it calls `$this->groupRepository->save($customerGroup)`
 * and ignores the return value, so by the time a plugin can look at the
 * controller's result there is nothing on the request that names the record
 * that was just created. `id` is only present when EDITING.
 *
 * Being set is also the success signal. The controller performs exactly one
 * save, and a save that throws never reaches the repository's return, so an
 * empty holder means either "nothing was saved" or "the save failed" — and in
 * both of those cases core's own redirect is the right one.
 *
 * Request-scoped by construction: the object manager shares one instance per
 * request and there is nothing to reset between requests because there is no
 * next request in the same process.
 */
class LastSavedGroup
{
    private ?int $groupId = null;

    /**
     * Remember the group a repository save just returned.
     *
     * @param int|null $groupId
     * @return void
     */
    public function remember(?int $groupId): void
    {
        if ($groupId !== null && $groupId > 0) {
            $this->groupId = $groupId;
        }
    }

    /**
     * The group saved during this request, or null if none was.
     *
     * @return int|null
     */
    public function getId(): ?int
    {
        return $this->groupId;
    }
}
