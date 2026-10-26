<?php

declare(strict_types=1);

namespace Nebula\Theme\ViewModel;

use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * What the ACL resource tree snippet needs from whoever is supplying it.
 *
 * Two admin pages grant the same permissions from the same tree: an admin role,
 * and an API integration. The tree, its cascade behaviour, its search and its
 * All-versus-Custom toggle are identical; only where the current selection comes
 * from differs, a role id in one case and an integration id in the other.
 *
 * Extracted so the template can serve both without either page knowing about the
 * other. The alternative was a second copy of ~300 lines of tree markup, which
 * would have drifted the first time someone fixed a cascade bug in one of them.
 */
interface AclResourceTreeInterface extends ArgumentInterface
{
    /**
     * The resource tree, as nested arrays of ACL nodes.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getTree(): array;

    /**
     * Resource ids currently granted.
     *
     * @return array<int, string>
     */
    public function getSelectedResources(): array;

    /**
     * Whether the selection is the root resource, meaning everything.
     */
    public function isEverythingAllowed(): bool;

    /**
     * Id of the root ACL resource, which stands for "all".
     */
    public function getRootResourceId(): string;

    /**
     * Flat id => node lookup over the tree, for search and cascade.
     *
     * @return array<string, array<string, mixed>>
     */
    public function getFlatIndex(): array;

    /**
     * Ids that must start expanded so the current selection is visible.
     *
     * @return array<string, bool>
     */
    public function getExpandedAncestors(): array;
}
