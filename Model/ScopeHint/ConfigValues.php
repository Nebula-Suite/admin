<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\ScopeHint;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Store\Model\ScopeInterface;

/**
 * Config values for the scope hint: what each scope saved itself, and what it ends up with.
 *
 * ScopeConfig only answers the effective value, which a store view inherits from its website
 * or from Default Config, so it cannot tell where a value comes from. The saved rows can; they
 * are read once per request, in one query, because the hint runs for every field on the page.
 */
class ConfigValues
{
    public const WEBSITES = ScopeInterface::SCOPE_WEBSITES;
    public const STORES = ScopeInterface::SCOPE_STORES;

    /** @var array<string, array<string, array<int, mixed>>>|null path => scope => scope id => value */
    private ?array $saved = null;

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    /**
     * Values saved on websites and store views for one path.
     *
     * @return array{websites: array<int, mixed>, stores: array<int, mixed>}
     */
    public function saved(string $path): array
    {
        if ($this->saved === null) {
            $this->saved = [];
            $connection = $this->resource->getConnection();
            $select = $connection->select()
                ->from($this->resource->getTableName('core_config_data'), ['path', 'scope', 'scope_id', 'value'])
                ->where('scope IN (?)', [self::WEBSITES, self::STORES]);
            foreach ($connection->fetchAll($select) as $row) {
                $this->saved[(string) $row['path']][(string) $row['scope']][(int) $row['scope_id']] = $row['value'];
            }
        }

        return ($this->saved[$path] ?? []) + [self::WEBSITES => [], self::STORES => []];
    }

    /**
     * The value Default Config ends up with, config.xml defaults included.
     */
    public function defaultValue(string $path): mixed
    {
        return $this->scopeConfig->getValue($path);
    }

    /**
     * The value a website ends up with: its own, else Default Config's.
     */
    public function websiteValue(string $path, int $websiteId): mixed
    {
        return $this->scopeConfig->getValue($path, ScopeInterface::SCOPE_WEBSITE, $websiteId);
    }
}
