<?php

declare(strict_types=1);

namespace Nebula\Core\Plugin;

use Magento\Framework\App\Area;
use Magento\Theme\Model\View\Design;
use Nebula\Core\Model\Theme\AdminThemeResolver;

/**
 * Applies Nebula's admin theme to every adminhtml request.
 *
 * The theme it applies is no longer a constant here: see {@see AdminThemeResolver},
 * which reads `nebula/theme/admin_theme` and accepts any theme inheriting from
 * Nebula/backend, so a merchant child theme can override theme-level files.
 * The frontend area is never touched.
 */
class ForceAdminTheme
{
    /**
     * @param AdminThemeResolver $themeResolver Decides which theme adminhtml gets.
     */
    public function __construct(private readonly AdminThemeResolver $themeResolver)
    {
    }

    /**
     * Swap the requested theme for Nebula's on adminhtml requests.
     *
     * @param Design $subject Design model being configured.
     * @param mixed $themeId Theme the caller asked for; kept as-is outside adminhtml.
     * @param string|null $area Area being set, or null when the subject's own area decides.
     *
     * @return array{0: mixed, 1: ?string}
     */
    public function beforeSetDesignTheme(
        Design $subject,
        mixed $themeId = null,
        ?string $area = null
    ): array {
        if ($area === Area::AREA_ADMINHTML || ($area === null && $subject->getArea() === Area::AREA_ADMINHTML)) {
            return [$this->themeResolver->resolve(), $area];
        }

        return [$themeId, $area];
    }
}
