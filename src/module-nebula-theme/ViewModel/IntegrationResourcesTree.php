<?php

declare(strict_types=1);

namespace Nebula\Theme\ViewModel;

use Magento\Framework\Acl\AclResource\ProviderInterface as AclResourceProviderInterface;
use Magento\Framework\Acl\RootResource;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Registry;
use Magento\Integration\Api\IntegrationServiceInterface;
use Magento\Integration\Controller\Adminhtml\Integration as IntegrationController;
use Psr\Log\LoggerInterface;

/**
 * The ACL resource tree on the integration's API tab.
 *
 * Same tree as admin roles, which is why it shares their base class; only the
 * granted set differs. Core reads it from two places, and so does this: the
 * registry first, because a failed save re-renders the form and the admin's
 * unsaved ticks live there, then the stored permissions.
 *
 * The tree posts `resource[]` here as it does for roles, which is exactly what
 * `Integration\Save` reads back. The one difference is the everything case:
 * roles post `all=1` and integrations want `all_resources=1`, which the
 * definition names on the snippet node rather than the tree assuming either.
 */
class IntegrationResourcesTree extends AbstractAclResourceTree
{
    /** @var array<int, string>|null selected resource ids (memoised) */
    private ?array $selectedResources = null;

    public function __construct(
        AclResourceProviderInterface $aclResourceProvider,
        RootResource $rootResource,
        private readonly IntegrationServiceInterface $integrationService,
        private readonly Registry $registry,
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

        $restored = $this->fromFailedSave();
        if ($restored !== null) {
            return $this->selectedResources = $restored;
        }

        $integrationId = (int) $this->request->getParam('id', 0);
        if ($integrationId === 0) {
            return $this->selectedResources = [];
        }

        try {
            $selected = $this->integrationService->getSelectedResources($integrationId);
        } catch (\Throwable $exception) {
            /*
             * Same shape as the role tree, and the same consequence: the integration form posts
             * its `resource[]` set verbatim, so saving after a failed read revokes every API
             * permission the integration held. The fallback stands until the owner decides
             * otherwise (P2-B3); the silence is what made it undiagnosable.
             */
            $this->logger->error(
                sprintf(
                    'Nebula: integration %d permissions could not be read; the tree renders '
                    . 'unchecked.',
                    $integrationId
                ),
                ['exception' => $exception]
            );

            return $this->selectedResources = [];
        }

        return $this->selectedResources = array_values(array_map('strval', (array) $selected));
    }

    /**
     * What the admin had ticked before a save failed, if anything. Core stashes
     * it in the registry so the re-rendered form does not silently discard it.
     *
     * @return array<int, string>|null
     */
    private function fromFailedSave(): ?array
    {
        $saved = $this->registry->registry(IntegrationController::REGISTRY_KEY_CURRENT_RESOURCE);
        if (!is_array($saved)) {
            return null;
        }

        if (!empty($saved['all_resources'])) {
            return [$this->getRootResourceId()];
        }

        return array_values(array_map('strval', (array) ($saved['resource'] ?? [])));
    }
}
