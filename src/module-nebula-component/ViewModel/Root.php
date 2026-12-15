<?php

declare(strict_types=1);

namespace Nebula\Component\ViewModel;

use Magento\Framework\App\State;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Nebula\Component\Model\Css\ProjectStylesheet;
use Nebula\Component\Model\Diagnostics\InertNoticePreference;
use Nebula\Component\Model\ModuleStylesheets;
use Nebula\Skin\Model\SkinLoader;

/**
 * ViewModel for Nebula's root template (Magento_Theme::root.phtml override).
 *
 * This is the canonical example of how ViewModels replace ObjectManager
 * lookups in Nebula phtml templates. Templates resolve the ViewModel via
 * `$block->getData('view_model')` after it's been bound via layout XML.
 */
class Root implements ArgumentInterface
{
    public function __construct(
        private readonly SkinLoader $skinLoader,
        private readonly State $appState,
        private readonly ModuleStylesheets $moduleStylesheets,
        private readonly ProjectStylesheet $projectStylesheet,
        private readonly UrlInterface $url,
        private readonly InertNoticePreference $inertNoticePreference,
        private readonly FormKey $formKey
    ) {
    }

    public function getInlineSkinCss(): string
    {
        return $this->skinLoader->getInlineCss();
    }

    /**
     * The install-built stylesheet (`bin/magento nebula:css:build`), or null when
     * there is none and the packaged `css/dist/app.css` serves. The mtime in the
     * query string is the cache-buster: the file keeps its name across rebuilds.
     */
    public function getProjectStylesheetUrl(): ?string
    {
        $mtime = $this->projectStylesheet->mtime();
        if ($mtime === null) {
            return null;
        }

        $base = rtrim((string) $this->url->getBaseUrl(['_type' => UrlInterface::URL_TYPE_MEDIA]), '/');

        return $base . '/' . ProjectStylesheet::RELATIVE_OUTPUT . '?v=' . $mtime;
    }

    /**
     * Asset ids of every enabled module's `view/adminhtml/web/css/module.css`,
     * for one `<link>` each after the theme's stylesheet and before the skin —
     * so a module can override the theme and the merchant can override both.
     *
     * @return list<string>
     */
    public function getModuleStylesheetIds(): array
    {
        return $this->moduleStylesheets->ids();
    }

    /**
     * Whether the compatibility shims in root.phtml should say what they swallowed.
     *
     * The shims exist so a page that asks for a mechanism Nebula removed degrades instead of
     * throwing. Degrading quietly is what let three dead `require()` calls live in our own
     * templates for months, so each shim now names itself and its caller. A merchant has nothing
     * to do with that information, so it is developer mode only.
     *
     * `getMode()` reads MAGE_MODE out of env.php and never throws, unlike the area-code getters.
     */
    public function isDeveloperMode(): bool
    {
        return $this->appState->getMode() === State::MODE_DEVELOPER;
    }

    /**
     * The admin form key, for `window.FORM_KEY` as the stock admin sets it.
     *
     * Third-party admin JS reads the global to build POST bodies; the hidden input is not an
     * option for code that runs before the DOM is parsed.
     */
    public function getFormKey(): string
    {
        return $this->formKey->getFormKey();
    }

    /**
     * Whether this administrator sees the inert-call notice pill (#325).
     *
     * Only the pill. The console warnings the shims emit are the witness for a
     * swallowed call and are never gated on this, or on anything else a user
     * can switch.
     *
     * @return bool
     */
    public function isInertNoticeVisible(): bool
    {
        return $this->inertNoticePreference->isPillVisible();
    }
}
