<?php

declare(strict_types=1);

namespace Nebula\ThemeSwitcher\Observer;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Nebula\ThemeSwitcher\Helper\Config;
use Nebula\ThemeSwitcher\Model\ActiveThemeWriter;

/**
 * Makes Stores > Configuration > Advanced > Admin > Admin Design mean something again.
 *
 * That field is MageOS_ThemeAdminhtmlSwitcher's and writes the shared path. Our plugin runs after
 * theirs and answers from our own path, so saving the field changed nothing on screen while the
 * page it was saved on reported the new theme — the worst kind of no-op, and the one a merchant
 * reaches for when the switcher widget itself is unreachable. Mirroring the saved value onto our
 * path makes the field authoritative again, and keeps the two settings from drifting apart.
 *
 * Only fires for a save that actually touched the field: the shared path carries MageOS's default
 * of MageOS/m137-admin-theme when nothing was ever stored, so mirroring on every Admin-section
 * save would flip an untouched install to a theme no one asked for.
 */
class MirrorSharedActiveThemeSetting implements ObserverInterface
{
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly ActiveThemeWriter $activeThemeWriter
    ) {}

    public function execute(Observer $observer): void
    {
        $changedPaths = $observer->getData('changed_paths');
        if (
            !is_array($changedPaths)
            || !in_array(Config::XML_PATH_SHARED_ACTIVE_THEME, $changedPaths, true)
        ) {
            return;
        }

        $themeCode = (string) $this->scopeConfig->getValue(
            Config::XML_PATH_SHARED_ACTIVE_THEME,
            ScopeConfigInterface::SCOPE_TYPE_DEFAULT
        );

        if ($themeCode === '') {
            return;
        }

        $this->activeThemeWriter->write($themeCode);
    }
}
