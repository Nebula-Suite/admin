<?php

declare(strict_types=1);

namespace Nebula\Roles\Model;

/**
 * One template, already resolved against the ACL resources this installation
 * actually has.
 *
 * The split between {@see getGrants()} and {@see getMissingResources()} is the
 * whole point of the class. A template written today references ids that will
 * not exist on some install and will miss ids a later Magento adds, so resolving
 * has to answer two questions at once: what can be granted here, and what could
 * not be found. Silently granting 68 of 71 is the failure this prevents.
 */
class RoleTemplate
{
    /**
     * @param array<int, string> $grants resources present on this installation
     * @param array<int, string> $missingResources declared but not installed
     */
    public function __construct(
        private readonly string $id,
        private readonly string $label,
        private readonly string $description,
        private readonly int $sortOrder,
        private readonly int $version,
        private readonly array $grants,
        private readonly array $missingResources
    ) {
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    /**
     * What the template does not enforce, in its own words. Shown beside the
     * label, because a role called "Sales Agent" that cannot actually stop a
     * refund needs to say so where the choice is made.
     */
    public function getDescription(): string
    {
        return $this->description;
    }

    public function getSortOrder(): int
    {
        return $this->sortOrder;
    }

    public function getVersion(): int
    {
        return $this->version;
    }

    /**
     * Grantable resource ids, in declaration order.
     *
     * @return array<int, string>
     */
    public function getGrants(): array
    {
        return $this->grants;
    }

    /**
     * Declared resources this installation does not have — a different Magento
     * version, or an extension that is not installed.
     *
     * @return array<int, string>
     */
    public function getMissingResources(): array
    {
        return $this->missingResources;
    }

    /**
     * True when the template can be applied exactly as written.
     */
    public function isComplete(): bool
    {
        return $this->missingResources === [];
    }
}
