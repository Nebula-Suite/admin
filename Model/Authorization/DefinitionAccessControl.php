<?php

declare(strict_types=1);

namespace Nebula\Component\Model\Authorization;

use Magento\Framework\AuthorizationInterface;
use Psr\Log\LoggerInterface;

/**
 * Authorizes access to a Nebula grid/form definition against Magento ACL.
 *
 * This is the single, canonical place that turns a definition's `acl` into an
 * allow/deny decision. Every entry point — the grid/form Blocks and the
 * grid/form data controllers' `_isAllowed()` hooks — routes through here so the
 * default-deny rule cannot be re-introduced by an inline `?? 'Magento_Backend::admin'`
 * fallback at any one call site.
 */
class DefinitionAccessControl
{
    /**
     * @param \Magento\Framework\AuthorizationInterface $authorization
     * @param \Psr\Log\LoggerInterface|null $logger
     */
    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly ?LoggerInterface $logger = null
    ) {
    }

    /**
     * Returns true when the current admin is authorized for the definition's
     * ACL resource. Default-deny: a definition that omits (or empties) `acl` is
     * denied outright — it does NOT fall back to a broad "any authenticated
     * admin" resource. A missing acl therefore fails closed, and an author must
     * declare the resource explicitly. When that happens a warning is logged
     * naming the definition, so a third-party author sees exactly why their
     * screen 403s and how to fix it. DefinitionAclCoverageTest flags any shipped
     * standalone definition missing an acl at build time, so this runtime deny is
     * a backstop, not the first line of defence.
     *
     * @param array<string, mixed> $definition
     * @return bool
     */
    public function isAllowed(array $definition): bool
    {
        // Treat a missing OR empty `acl` as unset — `??` alone leaves an empty
        // string, which would authorize against an empty ACL resource.
        $acl = (string) ($definition['acl'] ?? '');
        if ($acl === '') {
            $this->logger?->warning(sprintf(
                'Nebula definition "%s" declares no acl and is denied by default; '
                . 'declare an "acl" resource in the definition to grant access.',
                (string) ($definition['id'] ?? 'unknown')
            ));

            return false;
        }

        foreach (array_unique(array_merge([$acl], (array) ($definition['_requiredAcl'] ?? []))) as $resource) {
            if (!is_string($resource) || $resource === '' || !$this->authorization->isAllowed($resource)) {
                return false;
            }
        }
        return true;
    }
}
