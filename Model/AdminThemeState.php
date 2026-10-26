<?php

declare(strict_types=1);

namespace Nebula\ThemeSwitcher\Model;

use Nebula\Core\Api\V1\AdminThemeStateInterface;
use Nebula\ThemeSwitcher\Helper\Config;

/**
 * The switcher's answer to Nebula's question, replacing the free package's constant `true`.
 *
 * A disabled module answers true as well, and that is the load-bearing case: with the module off,
 * `OverrideForceAdminTheme` stops overriding and ForceAdminTheme's `Nebula/backend` stands, so
 * Nebula IS rendering. Reading the theme setting without the enabled flag would strand an install
 * that turned the module off while a legacy theme was configured — Nebula on screen, every
 * Nebula replacement stood down, which is the unstyled half-admin this contract exists to prevent.
 */
class AdminThemeState implements AdminThemeStateInterface
{
    public function __construct(
        private readonly Config $config
    ) {}

    public function isNebulaRendering(): bool
    {
        if (!$this->config->isEnabled()) {
            return true;
        }

        return $this->config->isNebulaActive();
    }
}
