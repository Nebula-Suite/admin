<?php

declare(strict_types=1);

namespace Nebula\Roles\Model;

use Magento\Framework\Acl\AclResource\ProviderInterface as AclResourceProviderInterface;
use Magento\Framework\Acl\RootResource;
use Nebula\Roles\Model\Config\Data as RolesConfig;

/**
 * The declared templates, resolved against this installation's ACL tree.
 *
 * Everything here exists to serve one requirement from the plan: **unknown
 * resource ids are skipped, not fatal, and are reported**. ACL resources come
 * and go with Magento versions and with every extension installed, so a template
 * that references an id this install does not have must still be usable — and
 * must say what it could not grant. Applying 68 of 71 resources without a word
 * is how a role ends up quietly less privileged than the person who applied it
 * believes.
 *
 * The companion rule needs no code and is worth stating anyway: **a new resource
 * defaults to withheld.** A template cannot grant what it does not know about,
 * so a Magento upgrade that adds a resource leaves existing roles without it.
 * That is the safe direction, and it is a property of copy-never-link rather
 * than something enforced here.
 */
class TemplateRegistry
{
    /**
     * Resources every template is granted on top of what it declares, because without them the
     * role cannot sign in at all.
     *
     * Magento 2.4 requires every administrator to satisfy two-step verification, and the screens
     * that answer it are themselves ACL-guarded. `Tfa\Index` — the entry point every sign-in
     * passes through — plus `Tfa\Requestconfig` and `Tfa\ProviderSelection` need
     * `Magento_TwoFactorAuth::tfa`. `Tfa\Configure`, the enrolment screen a user who has no
     * provider yet is sent to when no provider is forced (Magento's default), needs
     * `Magento_TwoFactorAuth::config`. A role holding neither is refused the screen that would let
     * it complete two-step and reaches **no route at all**, which reads as a permission bug in
     * whatever it was trying to open. Eight of the ten shipped templates could not sign in
     * (#287).
     *
     * Both are leaves in the ACL tree, so granting them widens nothing else: neither carries
     * descendants, and reaching Stores > Configuration still needs `Magento_Config::config`,
     * which no template here grants.
     *
     * It lives in the registry rather than in `roles.xml` because the failure was a template
     * being written without it. Nothing about describing a job implies an authentication
     * resource, so the eleventh template would have omitted it too.
     */
    private const SIGN_IN_FLOOR = [
        'Magento_TwoFactorAuth::tfa',
        'Magento_TwoFactorAuth::config',
    ];

    /** @var array<string, RoleTemplate>|null */
    private ?array $templates = null;

    /** @var array<string, true>|null */
    private ?array $installedResources = null;

    public function __construct(
        private readonly RolesConfig $config,
        private readonly AclResourceProviderInterface $aclResourceProvider,
        private readonly RootResource $rootResource
    ) {
    }

    /**
     * Every template, in sortOrder then declaration order.
     *
     * @return array<string, RoleTemplate>
     */
    public function getAll(): array
    {
        if ($this->templates === null) {
            $this->templates = [];

            /** @var array<string, mixed> $declaration */
            foreach ($this->config->get() as $id => $declaration) {
                if (!is_array($declaration)) {
                    continue;
                }
                $this->templates[(string) $id] = $this->resolve((string) $id, $declaration);
            }
        }

        return $this->templates;
    }

    public function get(string $id): ?RoleTemplate
    {
        return $this->getAll()[$id] ?? null;
    }

    /**
     * The health view: which templates cannot be applied in full on this
     * installation, and what each is missing.
     *
     * Cheap to build and worth having, because drift is silent otherwise — the
     * set rots one Magento upgrade at a time and nothing says so.
     *
     * @return array<string, array<int, string>> template id => missing resources
     */
    public function getDrift(): array
    {
        $drift = [];

        foreach ($this->getAll() as $id => $template) {
            if (!$template->isComplete()) {
                $drift[$id] = $template->getMissingResources();
            }
        }

        return $drift;
    }

    /**
     * @param array<string, mixed> $declaration
     */
    private function resolve(string $id, array $declaration): RoleTemplate
    {
        $installed = $this->getInstalledResources();

        $grants = [];
        $missing = [];

        /** @var array<int|string, mixed> $declared */
        $declared = is_array($declaration['grants'] ?? null) ? $declaration['grants'] : [];

        foreach ($declared as $key => $value) {
            // Converter emits ['resource' =>, 'subtree' =>, 'except' =>]. A bare
            // string is accepted too, so a hand-built array in a test does not
            // have to know the full shape.
            if (is_string($value)) {
                $resource = trim($value);
                $subtree = false;
                $except = [];
            } elseif (is_array($value)) {
                $resource = trim((string) ($value['resource'] ?? $key));
                $subtree = (bool) ($value['subtree'] ?? false);
                $except = is_array($value['except'] ?? null) ? $value['except'] : [];
            } else {
                continue;
            }

            if ($resource === '') {
                continue;
            }

            if (!isset($installed[$resource])) {
                // The root of the grant is absent, so nothing under it can be
                // granted either. Report the root; listing descendants that were
                // never going to resolve would be noise.
                $missing[] = $resource;
                continue;
            }

            if (!$subtree) {
                $grants[] = $resource;
                continue;
            }

            // Expand against the live tree, so a Magento upgrade that adds a
            // resource under an already-granted node is picked up without the
            // template being rewritten.
            $expanded = $this->subtreeOf($resource);

            foreach ($except as $excepted) {
                $excepted = trim((string) $excepted);
                if ($excepted === '') {
                    continue;
                }
                // An exception removes its own subtree, matching the cascade the
                // role form applies when a parent is unticked.
                $expanded = array_values(array_diff($expanded, $this->subtreeOf($excepted)));
            }

            // NOT `$id` — that is this method's template-id parameter, and
            // reusing it here silently renamed every template with a subtree
            // grant to its own last resource. See the identity tests below.
            foreach ($expanded as $expandedId) {
                $grants[] = $expandedId;
            }
        }

        $grants = $this->withSignInFloor($grants);

        return new RoleTemplate(
            $id,
            (string) ($declaration['label'] ?? $id),
            (string) ($declaration['description'] ?? ''),
            (int) ($declaration['sortOrder'] ?? 0),
            (int) ($declaration['version'] ?? 1),
            array_values(array_unique($grants)),
            array_values(array_unique($missing))
        );
    }

    /**
     * The declared grants plus whatever of the sign-in floor this install has.
     *
     * Two deliberate silences:
     *
     *  - **A floor resource the install does not have is skipped without a word.** Absence means
     *    `Magento_TwoFactorAuth` is not installed, so there is no two-step to answer and nothing
     *    to grant. It is not reported through {@see getDrift()} either: drift answers "what did
     *    this template promise that I could not deliver", and no template promises this.
     *  - **A template holding the root resource is left exactly as declared.** Root already
     *    implies every resource, and Magento writes a single allow row only when the posted set is
     *    exactly the root id (`Rules::saveRel()`, in `Magento_Authorization`). Appending a second
     *    id turns "All" into an explicit per-resource list, so the Developer template would stop
     *    meaning all and start meaning everything that exists today.
     *
     * @param array<int, string> $grants
     * @return array<int, string>
     */
    private function withSignInFloor(array $grants): array
    {
        if (in_array($this->rootResource->getId(), $grants, true)) {
            return $grants;
        }

        $installed = $this->getInstalledResources();

        foreach (self::SIGN_IN_FLOOR as $resource) {
            if (isset($installed[$resource]) && !in_array($resource, $grants, true)) {
                $grants[] = $resource;
            }
        }

        return $grants;
    }

    /**
     * A resource and every resource beneath it, in tree order.
     *
     * Returns just the id itself when it is a leaf, or when it is not present —
     * callers check presence before asking.
     *
     * @return array<int, string>
     */
    private function subtreeOf(string $resource): array
    {
        $node = $this->findNode($this->aclResourceProvider->getAclResources(), $resource);

        if ($node === null) {
            return [$resource];
        }

        $ids = [];
        $this->collectIds([$node], $ids);

        return $ids;
    }

    /**
     * @param array<int, array<string, mixed>> $nodes
     * @return array<string, mixed>|null
     */
    private function findNode(array $nodes, string $resource): ?array
    {
        foreach ($nodes as $node) {
            if (($node['id'] ?? null) === $resource) {
                return $node;
            }

            if (isset($node['children']) && is_array($node['children'])) {
                $found = $this->findNode($node['children'], $resource);
                if ($found !== null) {
                    return $found;
                }
            }
        }

        return null;
    }

    /**
     * @param array<int, array<string, mixed>> $nodes
     * @param array<int, string> $out
     */
    private function collectIds(array $nodes, array &$out): void
    {
        foreach ($nodes as $node) {
            if (isset($node['id']) && is_string($node['id'])) {
                $out[] = $node['id'];
            }

            if (isset($node['children']) && is_array($node['children'])) {
                $this->collectIds($node['children'], $out);
            }
        }
    }

    /**
     * Flat set of every ACL resource id this installation has.
     *
     * @return array<string, true>
     */
    private function getInstalledResources(): array
    {
        if ($this->installedResources === null) {
            $this->installedResources = [];
            $this->collect($this->aclResourceProvider->getAclResources(), $this->installedResources);
        }

        return $this->installedResources;
    }

    /**
     * @param array<int, array<string, mixed>> $nodes
     * @param array<string, true> $out
     */
    private function collect(array $nodes, array &$out): void
    {
        foreach ($nodes as $node) {
            if (isset($node['id']) && is_string($node['id'])) {
                $out[$node['id']] = true;
            }

            if (isset($node['children']) && is_array($node['children'])) {
                $this->collect($node['children'], $out);
            }
        }
    }
}
