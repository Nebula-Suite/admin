<?php

declare(strict_types=1);

namespace Nebula\Core\Api\V1;

/**
 * Whether the admin page being built is being rendered BY Nebula.
 *
 * Nebula replaces core admin blocks by DI preference and intercepts core plugins, and those
 * replacements emit Nebula's markup: `nebula-*` classes, Alpine `x-data`, native `<details>`
 * disclosures. All of it is styled and driven by the Nebula theme's own stylesheet and bundle,
 * and none of it exists under Magento's admin theme or Mage-OS's. A replacement that runs anyway
 * does not degrade — it renders an unstyled, inert version of the screen it replaced, and the
 * screen it replaced is gone.
 *
 * So every interception that emits Nebula markup asks this first and falls through to the stock
 * behaviour when the answer is no. This is the one mechanism for that question; before it there
 * were three, each covering a different slice, and the ~50 interception points they did not cover
 * were how a legacy admin theme lost its Store Config panels (#33) and its media manager (#32).
 *
 * The default implementation answers true, because a package that ships an admin theme and forces
 * it is always the one rendering. Only the theme switcher can make the answer false, and it says
 * so by overriding this preference — which is why the question lives here, in the package that
 * owns the markup, rather than in the optional package that owns the choice.
 */
interface AdminThemeStateInterface
{
    public function isNebulaRendering(): bool;
}
