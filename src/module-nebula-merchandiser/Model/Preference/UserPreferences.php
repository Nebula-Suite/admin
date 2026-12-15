<?php

declare(strict_types=1);

namespace Nebula\Merchandiser\Model\Preference;

use Magento\Backend\Model\Auth\Session;
use Magento\Framework\App\ResourceConnection;
use Nebula\Merchandiser\Model\Config;

/**
 * Per-admin merchandiser preferences, stored as one JSON row per admin user in
 * `nebula_merchandiser_preference`.
 *
 * Preferences are a *narrowing* of the global config, never a widening: every
 * value is clamped by {@see Config} on the way in and on the way out, so a
 * stored row from an older release, a hand-edited table or a forged request can
 * only ever produce a legal value. That matters because these numbers become a
 * page size on a database read.
 *
 * The search switches only narrow: an admin can turn "include disabled" off
 * when the global config has it on, never on when the global config has it off,
 * and can raise the minimum query length, never lower it below the global one.
 * Adding to the top or bottom is a free choice, as it widens nothing.
 *
 * Unknown keys are dropped rather than kept. A preference blob is not a place
 * to smuggle state.
 */
class UserPreferences
{
    private const TABLE = 'nebula_merchandiser_preference';

    /** @var array<int, array<string, bool|int>>|null */
    private ?array $memo = null;

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly Session $authSession,
        private readonly Config $config
    ) {
    }

    /**
     * The effective settings for the signed-in admin: global config with that
     * admin's overrides applied.
     *
     * @return array{
     *     grid_columns: int, page_size: int, search_min_query_length: int,
     *     add_to_top: bool, search_include_assigned: bool,
     *     search_include_disabled: bool, search_include_invisible: bool
     * }
     */
    public function effective(): array
    {
        return $this->merge($this->stored($this->currentUserId()));
    }

    /**
     * What the global config allows, for the settings UI to disable switches an
     * admin cannot turn on.
     *
     * @return array{search_min_query_length: int, search_include_assigned: bool,
     *     search_include_disabled: bool, search_include_invisible: bool}
     */
    public function limits(): array
    {
        return [
            'search_min_query_length' => $this->config->minQueryLength(),
            'search_include_assigned' => $this->config->searchIncludesAssigned(),
            'search_include_disabled' => $this->config->searchIncludesDisabled(),
            'search_include_invisible' => $this->config->searchIncludesInvisible(),
        ];
    }

    /**
     * Store overrides for the signed-in admin and return the new effective set.
     *
     * @param array<string, mixed> $raw
     * @return array<string, bool|int>
     */
    public function save(array $raw): array
    {
        $userId = $this->currentUserId();
        if ($userId === 0) {
            // No session, no preference. The caller still gets the global set,
            // so a preference save can never be the reason a page fails.
            return $this->merge([]);
        }

        $clean = $this->sanitise($raw);

        $connection = $this->resource->getConnection();
        $connection->insertOnDuplicate(
            $this->resource->getTableName(self::TABLE),
            ['admin_user_id' => $userId, 'config' => json_encode($clean, JSON_THROW_ON_ERROR)],
            ['config']
        );

        $this->memo = null;

        return $this->merge($clean);
    }

    /**
     * @return array<string, bool|int>
     */
    private function stored(int $userId): array
    {
        if ($userId === 0) {
            return [];
        }

        if (isset($this->memo[$userId])) {
            return $this->memo[$userId];
        }

        $connection = $this->resource->getConnection();
        $json = (string) $connection->fetchOne(
            $connection->select()
                ->from($this->resource->getTableName(self::TABLE), ['config'])
                ->where('admin_user_id = ?', $userId)
        );

        $decoded = $json === '' ? [] : json_decode($json, true);
        $stored = is_array($decoded) ? $this->sanitise($decoded) : [];

        $this->memo[$userId] = $stored;

        return $stored;
    }

    /**
     * @param array<string, mixed> $raw
     * @return array<string, bool|int>
     */
    private function sanitise(array $raw): array
    {
        $clean = [];

        if (isset($raw['grid_columns'])) {
            $clean['grid_columns'] = $this->config->clampColumns((int) $raw['grid_columns']);
        }
        if (isset($raw['page_size'])) {
            $clean['page_size'] = $this->config->clampPageSize((int) $raw['page_size']);
        }
        if (isset($raw['search_min_query_length'])) {
            $clean['search_min_query_length'] = $this->config->clampQueryLength(
                (int) $raw['search_min_query_length']
            );
        }
        foreach (['add_to_top', 'search_include_assigned', 'search_include_disabled', 'search_include_invisible'] as $flag) {
            if (isset($raw[$flag])) {
                $clean[$flag] = (bool) (int) $raw[$flag];
            }
        }

        return $clean;
    }

    /**
     * @param array<string, bool|int> $overrides
     * @return array{
     *     grid_columns: int, page_size: int, search_min_query_length: int,
     *     add_to_top: bool, search_include_assigned: bool,
     *     search_include_disabled: bool, search_include_invisible: bool
     * }
     */
    private function merge(array $overrides): array
    {
        return [
            'grid_columns' => (int) ($overrides['grid_columns'] ?? $this->config->gridColumns()),
            'page_size' => (int) ($overrides['page_size'] ?? $this->config->pageSize()),
            'search_min_query_length' => max(
                $this->config->minQueryLength(),
                (int) ($overrides['search_min_query_length'] ?? 0)
            ),
            'add_to_top' => (bool) ($overrides['add_to_top'] ?? $this->config->addsToTop()),
            'search_include_assigned' => $this->config->searchIncludesAssigned()
                && (bool) ($overrides['search_include_assigned'] ?? true),
            'search_include_disabled' => $this->config->searchIncludesDisabled()
                && (bool) ($overrides['search_include_disabled'] ?? true),
            'search_include_invisible' => $this->config->searchIncludesInvisible()
                && (bool) ($overrides['search_include_invisible'] ?? true),
        ];
    }

    private function currentUserId(): int
    {
        return (int) ($this->authSession->getUser()?->getId() ?? 0);
    }
}
