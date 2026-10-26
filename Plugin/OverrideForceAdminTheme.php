<?php

declare(strict_types=1);

namespace Nebula\ThemeSwitcher\Plugin;

use Magento\Framework\App\Area;
use Magento\Theme\Model\View\Design;
use Nebula\ThemeSwitcher\Helper\Config;

/**
 * Runs at sortOrder 200, after Nebula\Core\Plugin\ForceAdminTheme (sortOrder 100).
 * ForceAdminTheme has already replaced $themeId with 'Nebula/backend' by the time we run.
 * When a theme other than the default is configured we override that forced value with the
 * user's choice — a legacy theme, or a registered child of Nebula (see Helper\Config::isNebulaActive()
 * for why a child is still "Nebula active").
 */
class OverrideForceAdminTheme
{
    public function __construct(
        private readonly Config $config
    ) {}

    public function beforeSetDesignTheme(
        Design $subject,
        mixed $themeId = null,
        ?string $area = null
    ): array {
        if (!$this->config->isEnabled()) {
            return [$themeId, $area];
        }

        $isAdminArea = $area === Area::AREA_ADMINHTML
            || ($area === null && $subject->getArea() === Area::AREA_ADMINHTML);

        if (!$isAdminArea) {
            return [$themeId, $area];
        }

        // Branch on the stored value, not on isNebulaActive(): a registered child of
        // Nebula answers "Nebula is active" (its plugins must run) yet is still the
        // theme the merchant asked to render. Only the default — unset, or Nebula
        // itself — is left to ForceAdminTheme, whose resolver reads Nebula's own
        // `nebula/theme/admin_theme` setting.
        $configured = $this->config->getActiveTheme();
        if ($configured === '' || $configured === Config::NEBULA_THEME_PATH) {
            return [$themeId, $area];
        }

        return [$configured, $area];
    }
}
