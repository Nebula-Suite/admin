<?php

declare(strict_types=1);

namespace Nebula\ThemeSwitcher\Model;

use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Nebula\ThemeSwitcher\Helper\Config;

/**
 * The single writer for the active admin theme.
 *
 * Two paths hold it — ours and the one MageOS_ThemeAdminhtmlSwitcher exposes in Stores >
 * Configuration — and only ours decides what renders. Writing them apart is how they end up
 * disagreeing, so both callers that can change the theme write through here.
 */
class ActiveThemeWriter
{
    /**
     * Theme switching in admin needs merged config + layout/block output refresh.
     * Avoid cleaning unrelated caches like full_page or compiled_config because
     * they add latency without helping the admin theme flip.
     */
    private const CACHE_TYPES = [
        'config',
        'layout',
        'block_html',
    ];

    public function __construct(
        private readonly WriterInterface $configWriter,
        private readonly TypeListInterface $cacheTypeList
    ) {}

    public function write(string $themeCode): void
    {
        foreach ([Config::XML_PATH_ACTIVE_THEME, Config::XML_PATH_SHARED_ACTIVE_THEME] as $path) {
            $this->configWriter->save(
                $path,
                $themeCode,
                ScopeConfigInterface::SCOPE_TYPE_DEFAULT,
                0
            );
        }

        foreach (self::CACHE_TYPES as $type) {
            $this->cacheTypeList->cleanType($type);
        }
    }
}
