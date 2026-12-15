<?php

declare(strict_types=1);

namespace Nebula\ThemeSwitcher\Block\Adminhtml\Header;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Theme\Model\ResourceModel\Theme\CollectionFactory;
use Nebula\ThemeSwitcher\Helper\Config;

class ThemeSwitcher extends Template
{
    protected $_template = 'Nebula_ThemeSwitcher::sidebar/theme-switcher.phtml';

    public function __construct(
        Context $context,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly CollectionFactory $themeCollectionFactory,
        private readonly Config $config,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function shouldDisplay(): bool
    {
        return $this->config->isEnabled();
    }

    public function getAvailableThemes(): array
    {
        $themes = [];
        $collection = $this->themeCollectionFactory->create();
        $collection->addFieldToFilter('area', 'adminhtml');

        foreach ($collection as $theme) {
            $themes[] = [
                'code'  => $theme->getCode(),
                'title' => $theme->getThemeTitle() ?: $theme->getCode(),
            ];
        }

        return $themes;
    }

    public function getCurrentTheme(): array
    {
        $currentCode = $this->getCurrentThemeCode();

        foreach ($this->getAvailableThemes() as $theme) {
            if ($theme['code'] === $currentCode) {
                return [
                    'code' => $theme['code'],
                    'title' => $this->getThemeLabel($theme),
                ];
            }
        }

        return [
            'code' => $currentCode,
            'title' => $this->getThemeLabel(['code' => $currentCode, 'title' => '']),
        ];
    }

    public function getOtherThemes(): array
    {
        $currentCode = $this->getCurrentThemeCode();

        return array_values(
            array_filter(
                $this->getAvailableThemes(),
                static fn(array $theme): bool => $theme['code'] !== $currentCode
            )
        );
    }

    /**
     * Short, clear names for the admin themes we know about.
     *
     * The registry titles are what each theme's own `theme.xml` happens to say, and they are long
     * and inconsistent: "Magento 2 backend", "M137 Admin Theme", "Nebula". In a 180px
     * sidebar the middle one wraps to three lines, and none of them answers the question the
     * switcher is actually asking, which is "whose admin is this".
     *
     * Keyed on the theme CODE rather than the title, because a code is stable and a title is
     * whatever the package last shipped. Anything not listed keeps its registry title, so a fourth
     * admin theme appears with a sensible name without this map being touched.
     */
    private const DISPLAY_NAMES = [
        'Magento/backend' => 'Magento Admin',
        'MageOS/m137-admin-theme' => 'Mage-OS Admin',
        'Nebula/backend' => 'Nebula Admin',
    ];

    /**
     * @param array{code:string,title:string} $theme
     */
    public function getThemeLabel(array $theme): string
    {
        if (isset(self::DISPLAY_NAMES[$theme['code']])) {
            return (string) __(self::DISPLAY_NAMES[$theme['code']]);
        }

        // No `?? ''` on either key: the shape is declared above and every caller in this class
        // builds it in full, so the fallbacks were unreachable rather than defensive.
        $title = trim($theme['title']);
        if ($title !== '') {
            return $title;
        }

        return basename($theme['code']);
    }

    public function isNebulaActive(): bool
    {
        return $this->config->isNebulaActive();
    }

    public function getCurrentThemeCode(): string
    {
        return (string) $this->scopeConfig->getValue(
            'nebula_theme_switcher/general/active_theme',
            ScopeConfigInterface::SCOPE_TYPE_DEFAULT
        ) ?: 'Nebula/backend';
    }

    public function getSwitchUrl(): string
    {
        return $this->getUrl('nebula_theme_switcher/theme/themeswitch');
    }
}
