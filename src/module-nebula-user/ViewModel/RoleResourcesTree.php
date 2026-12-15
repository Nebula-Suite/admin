<?php

declare(strict_types=1);

namespace Nebula\User\ViewModel;

use Magento\Authorization\Model\Acl\AclRetriever;
use Magento\Framework\Acl\AclResource\ProviderInterface as AclResourceProviderInterface;
use Magento\Framework\Acl\RootResource;
use Magento\Framework\App\RequestInterface;
use Psr\Log\LoggerInterface;
use Nebula\Theme\ViewModel\AbstractAclResourceTree;

/**
 * The ACL resource tree for the role edit page's "Role Resources" tab.
 *
 * Building and rendering the tree lives in {@see AbstractAclResourceTree}, which
 * the API integration form shares. What is specific to a role is only the
 * current selection: the allowed resource ids for the role named by the `rid`
 * request param, resolved the way stock
 * {@see \Magento\User\Block\Role\Tab\Edit} resolves them.
 *
 * The phtml template renders the tree as a nested checkbox group (input name
 * `resource[]`), with Alpine state for expand/collapse and a cascade so checking
 * a parent also checks every descendant.
 */
class RoleResourcesTree extends AbstractAclResourceTree
{
    /** @var array<int, string>|null selected resource ids (memoised) */
    private ?array $selectedResources = null;

    public function __construct(
        AclResourceProviderInterface $aclResourceProvider,
        RootResource $rootResource,
        private readonly AclRetriever $aclRetriever,
        private readonly RequestInterface $request,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($aclResourceProvider, $rootResource);
    }

    /**
     * @return array<int, string>
     */
    public function getSelectedResources(): array
    {
        if ($this->selectedResources !== null) {
            return $this->selectedResources;
        }

        $rid = (int) $this->request->getParam('rid', 0);
        if ($rid === 0) {
            return $this->selectedResources = [];
        }

        try {
            $allowed = $this->aclRetriever->getAllowedResourcesByRole($rid);
        } catch (\Throwable $exception) {
            /*
             * An unchecked tree is the safe direction to RENDER, and the wrong thing to SAVE.
             * `SaveRole` writes the posted `resource[]` set verbatim, so an administrator who
             * opens this page after a failed lookup and presses Save strips the role of every
             * permission it had — and the page gave no sign that it was showing a failure rather
             * than a role with nothing granted.
             *
             * The fallback is left as it was, because changing it is the owner's call (P2-B3).
             * The silence is not: an empty tree that was READ and an empty tree that was GUESSED
             * are indistinguishable in the admin, and this line is the only thing that tells them
             * apart afterwards.
             */
            $this->logger->error(
                sprintf('Nebula: role %d permissions could not be read; the tree renders unchecked.', $rid),
                ['exception' => $exception]
            );

            return $this->selectedResources = [];
        }

        return $this->selectedResources = array_values(array_map('strval', (array) $allowed));
    }
}
