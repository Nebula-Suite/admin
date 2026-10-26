<?php

declare(strict_types=1);

namespace Nebula\Merchandiser\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;

/**
 * Typed access to `nebula/merchandiser/*`.
 *
 * The defaults deliberately match Hyvä's Category Merchandiser 0.1.0 key for
 * key (minimum query length 3, 4 columns, 24 per page, new products to the top,
 * assigned products included in search, disabled and non-visible excluded), so
 * a merchant moving between the two finds the same behaviour rather than having
 * to relearn it. The Nebula-only keys are at the bottom.
 *
 * Every getter clamps. These values reach a paged database read and a rendered
 * grid, and a page size of 100000 from a hand-edited `core_config_data` row
 * should be a wide page, not an outage.
 */
class Config
{
    public const XML_PATH = 'nebula/merchandiser/';

    private const PAGE_SIZE_MIN = 12;
    private const PAGE_SIZE_MAX = 100;
    private const COLUMNS_MIN = 1;
    private const COLUMNS_MAX = 8;
    private const QUERY_LENGTH_MIN = 1;
    private const QUERY_LENGTH_MAX = 10;

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    public function isEnabled(): bool
    {
        return $this->flag('enabled', true);
    }

    public function searchIncludesAssigned(): bool
    {
        return $this->flag('search_include_assigned', true);
    }

    public function searchIncludesDisabled(): bool
    {
        return $this->flag('search_include_disabled', false);
    }

    public function searchIncludesInvisible(): bool
    {
        return $this->flag('search_include_invisible', false);
    }

    public function minQueryLength(): int
    {
        return $this->clamp('search_min_query_length', 3, self::QUERY_LENGTH_MIN, self::QUERY_LENGTH_MAX);
    }

    public function addsToTop(): bool
    {
        return $this->flag('add_to_top', true);
    }

    public function gridColumns(): int
    {
        return $this->clamp('grid_columns', 4, self::COLUMNS_MIN, self::COLUMNS_MAX);
    }

    public function pageSize(): int
    {
        return $this->clamp('page_size', 24, self::PAGE_SIZE_MIN, self::PAGE_SIZE_MAX);
    }

    /**
     * Warn when the category's default sort is not Position, because manual
     * order is invisible to a shopper unless the listing sorts by it.
     */
    public function warnsOnSortOrder(): bool
    {
        return $this->flag('warn_on_sort_order', true);
    }

    public function clampPageSize(int $pageSize): int
    {
        return max(self::PAGE_SIZE_MIN, min($pageSize, self::PAGE_SIZE_MAX));
    }

    public function clampColumns(int $columns): int
    {
        return max(self::COLUMNS_MIN, min($columns, self::COLUMNS_MAX));
    }

    public function clampQueryLength(int $length): int
    {
        return max(self::QUERY_LENGTH_MIN, min($length, self::QUERY_LENGTH_MAX));
    }

    private function flag(string $key, bool $default): bool
    {
        $value = $this->scopeConfig->getValue(self::XML_PATH . $key);

        return $value === null || $value === '' ? $default : (bool) (int) $value;
    }

    private function clamp(string $key, int $default, int $min, int $max): int
    {
        $value = $this->scopeConfig->getValue(self::XML_PATH . $key);
        $value = $value === null || $value === '' ? $default : (int) $value;

        return max($min, min($value, $max));
    }
}
