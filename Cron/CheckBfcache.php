<?php

declare(strict_types=1);

namespace Nebula\System\Cron;

use Nebula\System\Model\Bfcache\Checker;
use Nebula\System\Model\Bfcache\StatusStore;

/**
 * Daily storefront probe behind the bfcache admin notice.
 */
class CheckBfcache
{
    public function __construct(
        private readonly Checker $checker,
        private readonly StatusStore $status
    ) {
    }

    public function execute(): void
    {
        $this->status->save($this->checker->blockers($this->checker->check()));
    }
}
