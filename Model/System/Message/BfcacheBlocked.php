<?php

declare(strict_types=1);

namespace Nebula\System\Model\System\Message;

use Magento\Framework\Notification\MessageInterface;
use Nebula\System\Model\Bfcache\StatusStore;

/**
 * Admin system message shown while the last bfcache check found a blocker.
 */
class BfcacheBlocked implements MessageInterface
{
    public const GUIDE_URL = 'https://docs.nebula-suite.io/admin/developer/operations/bfcache/';

    public function __construct(private readonly StatusStore $status)
    {
    }

    public function getIdentity(): string
    {
        return hash('sha256', 'NEBULA_BFCACHE_BLOCKED');
    }

    public function isDisplayed(): bool
    {
        return $this->status->blockers() !== [];
    }

    public function getText(): string
    {
        return (string) __(
            'Storefront pages cannot use the browser back/forward cache, so Back reloads every page. '
            . '<a href="%1" target="_blank" rel="noopener">How to fix it</a>. '
            . 'Re-check with <code>bin/magento nebula:bfcache:check</code>.',
            self::GUIDE_URL
        );
    }

    public function getSeverity(): int
    {
        return self::SEVERITY_NOTICE;
    }
}
