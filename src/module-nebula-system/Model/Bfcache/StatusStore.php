<?php

declare(strict_types=1);

namespace Nebula\System\Model\Bfcache;

use Magento\Framework\FlagManager;

/**
 * Keeps the last check result in the flag table, so the dashboard never probes the storefront.
 */
class StatusStore
{
    private const FLAG = 'nebula_bfcache_blockers';

    public function __construct(private readonly FlagManager $flags)
    {
    }

    /**
     * @param list<string> $blockers
     */
    public function save(array $blockers): void
    {
        $this->flags->saveFlag(self::FLAG, $blockers);
    }

    /**
     * @return list<string>
     */
    public function blockers(): array
    {
        $data = $this->flags->getFlagData(self::FLAG);

        return is_array($data) ? array_values($data) : [];
    }
}
