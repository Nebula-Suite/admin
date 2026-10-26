<?php

declare(strict_types=1);

namespace Nebula\Core\ViewModel;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Branding inside the admin: the sidebar mark, the wordmark beside it, and the browser tab icon.
 *
 * {@see LoginBranding} already does this for the sign-in screen, and stopping there is an odd place
 * to stop: an agency reselling this admin brands the one screen their client sees before logging in
 * and none of the screens they work in all day.
 *
 * Same contract as the login panel, deliberately. An empty setting falls back to Nebula's own mark
 * and wording; a filled one is used verbatim. So an install that configures nothing is unchanged,
 * and an install that configures something gets exactly what it typed.
 *
 * Default scope only, for the same reason the login group is: there is one admin.
 */
class AdminBranding implements ArgumentInterface
{
    public const XML_PATH_LOGO = 'nebula/admin/logo';
    public const XML_PATH_WORDMARK = 'nebula/admin/wordmark';
    public const XML_PATH_FAVICON = 'nebula/admin/favicon';

    /** Where `Backend\Image\Logo` puts uploads, matching the `base_url` declared in system.xml. */
    private const UPLOAD_DIR = 'nebula/admin/';

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    /**
     * Configured sidebar logo, or null to let the caller keep the Nebula mark.
     *
     * Null rather than a default URL: the fallback is a theme view file, and only the template
     * knows how to resolve one. Returning a guessed media URL here would produce a broken image on
     * every unconfigured install, which is the failure this estate keeps writing down.
     */
    public function getLogoUrl(): ?string
    {
        return $this->mediaUrl(self::XML_PATH_LOGO);
    }

    /**
     * Configured browser tab icon, or null for the theme's own.
     */
    public function getFaviconUrl(): ?string
    {
        return $this->mediaUrl(self::XML_PATH_FAVICON);
    }

    /**
     * The word beside the mark. Empty config keeps "Nebula".
     *
     * Not translated, and that is the same reasoning {@see LoginBranding} records: admin-entered
     * text is typed in one language, and running it through the translator would look up a phrase
     * no CSV can contain. The default is translated; what a merchant types is not.
     */
    public function getWordmark(): string
    {
        $configured = trim((string) $this->scopeConfig->getValue(self::XML_PATH_WORDMARK));

        return $configured !== '' ? $configured : (string) __('Nebula');
    }

    /**
     * True when anything at all has been branded, so a template can skip the work when nothing has.
     */
    public function hasCustomBranding(): bool
    {
        return $this->getLogoUrl() !== null || $this->getFaviconUrl() !== null;
    }

    private function mediaUrl(string $path): ?string
    {
        $file = trim((string) $this->scopeConfig->getValue($path));
        if ($file === '') {
            return null;
        }

        $base = $this->storeManager->getStore()->getBaseUrl(UrlInterface::URL_TYPE_MEDIA);

        return rtrim($base, '/') . '/' . self::UPLOAD_DIR . ltrim($file, '/');
    }
}
