<?php

declare(strict_types=1);

namespace Nebula\Core\Model;

use Composer\InstalledVersions;

/**
 * Which Nebula tier this install is. The one answer every badge and every Pro prompt reads, so
 * they cannot disagree.
 *
 * The metapackage is the rule because Pro has no licence check and its module list changes over
 * time. A module-manager test made a Pro install with modules disabled, or one that had only run
 * `composer require`, look Free to the prompts while the badge said Pro.
 */
class Edition
{
    public const PRO_PACKAGE = 'nebula/pro';

    /**
     * Whether the Pro metapackage is installed. An unreadable Composer runtime answers false:
     * a Free badge on a Pro install is a wrong label, a Pro claim on a free one is a wrong sales claim.
     */
    public function isPro(): bool
    {
        try {
            return InstalledVersions::isInstalled(self::PRO_PACKAGE);
        } catch (\Throwable) {
            return false;
        }
    }
}
