<?php

declare(strict_types=1);

namespace Nebula\Core\Model;

use Nebula\Core\Api\V1\AdminThemeStateInterface;

/**
 * Nebula is rendering, because `Plugin\ForceAdminTheme` puts it in front of every admin request.
 *
 * Deliberately constant rather than a config read. On an install without the theme switcher there
 * is no way to be on another admin theme, so a lookup here would answer the same value at the cost
 * of a scope-config call on every block that asks. The switcher overrides the preference and pays
 * for the lookup only where the question can have two answers.
 */
class AdminThemeState implements AdminThemeStateInterface
{
    public function isNebulaRendering(): bool
    {
        return true;
    }
}
