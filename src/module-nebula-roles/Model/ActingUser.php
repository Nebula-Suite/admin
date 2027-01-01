<?php

declare(strict_types=1);

namespace Nebula\Roles\Model;

use Magento\Authorization\Model\ResourceModel\Role\CollectionFactory as RoleCollectionFactory;
use Magento\Authorization\Model\UserContextInterface;
use Magento\Framework\Acl\Builder as AclBuilder;
use Magento\Framework\Authorization\PolicyInterface;
use Magento\Framework\AuthorizationInterface;

/**
 * The admin user or integration a save is done for, and what its role allows: the user who queued the
 * job while a queued job runs, otherwise the signed-in one.
 */
class ActingUser implements AuthorizationInterface
{
    private const WITH_A_ROLE = [UserContextInterface::USER_TYPE_ADMIN, UserContextInterface::USER_TYPE_INTEGRATION];

    /** @var array{0: int, 1: int}|null id and type of the user who queued the running job */
    private ?array $jobUser = null;

    /** @var array<string, bool> */
    private array $answers = [];

    public function __construct(
        private readonly UserContextInterface $userContext,
        private readonly AuthorizationInterface $authorization,
        private readonly RoleCollectionFactory $roleCollectionFactory,
        private readonly PolicyInterface $policy,
        private readonly AclBuilder $aclBuilder
    ) {
    }

    /**
     * @return int|null null when nobody with a role is acting: scripts, cron, customers and guests
     */
    public function getUserId(): ?int
    {
        [$id, $type] = $this->jobUser ?? [$this->userContext->getUserId(), $this->userContext->getUserType()];

        return $id && in_array((int) $type, self::WITH_A_ROLE, true) ? (int) $id : null;
    }

    /**
     * @param string $resource
     * @param string|null $privilege
     */
    public function isAllowed($resource, $privilege = null): bool
    {
        return $this->answers[$resource . '|' . $privilege] ??= $this->jobUser === null
            ? (bool) $this->authorization->isAllowed($resource, $privilege)
            : (bool) $this->policy->isAllowed($this->roleIdOf(...$this->jobUser), $resource, $privilege);
    }

    /**
     * Runs a queued job with the rights its user has now.
     *
     * @param int|null $userId null when nobody is known to have queued it
     */
    public function runJob(?int $userId, ?int $userType, callable $job): mixed
    {
        $previous = $this->jobUser;
        $this->switchTo($userId === null ? null : [$userId, (int) $userType]);

        try {
            return $job();
        } finally {
            $this->switchTo($previous);
        }
    }

    /**
     * @param array{0: int, 1: int}|null $jobUser
     */
    private function switchTo(?array $jobUser): void
    {
        $this->jobUser = $jobUser;
        $this->answers = [];
        // Core builds it with the rules of the first role that asks, and one process runs the jobs of many users.
        $this->aclBuilder->resetRuntimeAcl();
    }

    private function roleIdOf(int $userId, int $userType): ?string
    {
        $role = $this->roleCollectionFactory->create()
            ->setUserFilter($userId, (string) $userType)
            ->getFirstItem();

        return $role->getId() ? (string) $role->getId() : null;
    }
}
