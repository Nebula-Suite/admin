<?php

declare(strict_types=1);

namespace Nebula\Grid\Model;

use Magento\Backend\Model\Auth\Session;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Serialize\Serializer\Json;
use Nebula\Grid\Api\V1\Data\GridViewInterface;
use Nebula\Grid\Api\V1\Data\GridViewInterfaceFactory;
use Nebula\Grid\Api\V1\GridViewRepositoryInterface;
use Nebula\Grid\Model\ResourceModel\GridView as GridViewResource;

/**
 * Security core of the saved-views feature: scopes every read/write to the current
 * admin user and owns the per-grid default-view toggle + config JSON validation.
 * Controllers never touch the repository directly for anything that carries a
 * `view_id` — they go through here so a request can never read or mutate a view that
 * belongs to a different admin.
 */
class GridViewManager
{
    public function __construct(
        private readonly GridViewRepositoryInterface $repository,
        private readonly GridViewInterfaceFactory $viewFactory,
        private readonly Session $authSession,
        private readonly Json $json,
        private readonly GridViewResource $resource,
    ) {
    }

    /**
     * @throws LocalizedException when no admin user is present in the session.
     */
    public function currentUserId(): int
    {
        $userId = $this->authSession->getUser()?->getId();
        if ($userId === null) {
            throw new LocalizedException(__('No admin user in session.'));
        }

        return (int) $userId;
    }

    /**
     * Creates a new view (when $viewId is null) or updates an owned one. The
     * `admin_user_id` is always (re)stamped to the current session user, and the
     * config JSON is validated/normalized before it is persisted.
     *
     * @throws LocalizedException when $viewId is given but belongs to another admin,
     *      or when $name is empty/whitespace-only after trimming (spec §7: the
     *      client blocks this too, but a direct POST must not bypass it).
     */
    public function saveForCurrentUser(
        string $gridId,
        string $name,
        string $configJson,
        ?int $viewId = null
    ): GridViewInterface {
        $currentUserId = $this->currentUserId();

        $name = trim($name);
        if ($name === '') {
            throw new LocalizedException(__('View name is required.'));
        }
        // Column is varchar(255); cap rather than let the DB reject the save.
        $name = mb_substr($name, 0, 255);

        $view = $viewId === null ? $this->viewFactory->create() : $this->loadOwned($viewId, $currentUserId);

        $view->setAdminUserId($currentUserId);
        $view->setGridId($gridId);
        $view->setName($name);
        $view->setConfig($this->normalizeConfig($configJson));

        return $this->repository->save($view);
    }

    /**
     * Makes $viewId the only default view for its (user, grid) pair. Every other
     * currently-default view owned by the current user on the same grid is unset
     * first, then the target is set — all inside one DB transaction.
     *
     * @throws LocalizedException when $viewId belongs to another admin.
     */
    public function setDefault(int $viewId): void
    {
        $currentUserId = $this->currentUserId();
        $target = $this->loadOwned($viewId, $currentUserId);

        $connection = $this->resource->getConnection();
        $connection->beginTransaction();
        try {
            foreach ($this->repository->getListForUser($currentUserId, $target->getGridId()) as $view) {
                if ($view->getViewId() === $viewId || !$view->getIsDefault()) {
                    continue;
                }
                $view->setIsDefault(false);
                $this->repository->save($view);
            }

            $target->setIsDefault(true);
            $this->repository->save($target);

            $connection->commit();
        } catch (\Throwable $e) {
            $connection->rollBack();
            throw $e;
        }
    }

    /**
     * @throws LocalizedException when $viewId belongs to another admin.
     */
    public function deleteForCurrentUser(int $viewId): void
    {
        $this->loadOwned($viewId, $this->currentUserId());
        $this->repository->deleteById($viewId);
    }

    /**
     * Decodes + validates a saved-view config JSON string, returning only the
     * recognized, well-shaped keys as a PHP array (see normalizeConfig()).
     *
     * @return array<string, mixed>
     */
    public function getConfigArray(string $json): array
    {
        return $this->buildNormalizedConfig($this->decode($json));
    }

    /**
     * Decodes $json, keeps only the recognized keys in validated/coerced form, and
     * re-encodes. Unrecognized top-level keys are dropped; input that cannot be
     * decoded as a JSON object/array is treated as an empty config rather than
     * throwing, since this only ever gates a UI convenience payload.
     */
    public function normalizeConfig(string $json): string
    {
        $normalized = $this->getConfigArray($json);
        if ($normalized === []) {
            // json_encode([]) would yield "[]"; a saved-view config is always an
            // object shape, so the empty case is special-cased to "{}".
            return '{}';
        }

        return $this->json->serialize($normalized);
    }

    /**
     * @throws LocalizedException when the view does not exist OR belongs to another
     *      admin — both raise the SAME generic "View not found." so the two cases are
     *      indistinguishable to a probing admin (no enumeration oracle, no leak of
     *      whether a given view id exists under someone else's account).
     */
    private function loadOwned(int $viewId, int $currentUserId): GridViewInterface
    {
        try {
            $view = $this->repository->getById($viewId);
        } catch (NoSuchEntityException $e) {
            // A missing id and a foreign (someone else's) id MUST look identical to a
            // probing admin: NoSuchEntityException echoes the id, so collapse it into the
            // same generic "View not found." the ownership check below raises. Without this,
            // the exception type alone distinguishes "doesn't exist" from "isn't yours".
            throw new LocalizedException(__('View not found.'), $e);
        }

        if ($view->getAdminUserId() !== $currentUserId) {
            throw new LocalizedException(__('View not found.'));
        }

        return $view;
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(string $json): array
    {
        try {
            $decoded = $this->json->unserialize($json);
        } catch (\Throwable) {
            return [];
        }

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @param array<string, mixed> $decoded
     * @return array<string, mixed>
     */
    private function buildNormalizedConfig(array $decoded): array
    {
        $normalized = [];

        $filters = $this->normalizeFilters($decoded['filters'] ?? null);
        if ($filters !== []) {
            $normalized['filters'] = $filters;
        }

        $sort = $this->normalizeSort($decoded['sort'] ?? null);
        if ($sort !== null) {
            $normalized['sort'] = $sort;
        }

        $pageSize = $decoded['pageSize'] ?? null;
        if (is_int($pageSize) && $pageSize > 0) {
            $normalized['pageSize'] = $pageSize;
        }

        $hiddenColumns = $this->normalizeHiddenColumns($decoded['hiddenColumns'] ?? null);
        if ($hiddenColumns !== []) {
            $normalized['hiddenColumns'] = $hiddenColumns;
        }

        return $normalized;
    }

    /**
     * Keeps only string-keyed, scalar-valued entries.
     *
     * @return array<string, int|float|string|bool>
     */
    private function normalizeFilters(mixed $filters): array
    {
        if (!is_array($filters)) {
            return [];
        }

        $result = [];
        foreach ($filters as $key => $value) {
            if (is_string($key) && is_scalar($value)) {
                $result[$key] = $value;
            }
        }

        return $result;
    }

    /**
     * Requires a non-empty string `field`; `direction` is coerced to 'asc' unless it
     * is exactly 'desc'. A shape without a usable `field` is dropped entirely.
     *
     * @return array{field: string, direction: string}|null
     */
    private function normalizeSort(mixed $sort): ?array
    {
        if (!is_array($sort) || !is_string($sort['field'] ?? null) || $sort['field'] === '') {
            return null;
        }

        return [
            'field' => $sort['field'],
            'direction' => ($sort['direction'] ?? null) === 'desc' ? 'desc' : 'asc',
        ];
    }

    /**
     * Keeps only string entries, reindexed as a plain list.
     *
     * @return list<string>
     */
    private function normalizeHiddenColumns(mixed $hiddenColumns): array
    {
        if (!is_array($hiddenColumns)) {
            return [];
        }

        return array_values(array_filter($hiddenColumns, static fn (mixed $value): bool => is_string($value)));
    }
}
