<?php

declare(strict_types=1);

namespace Nebula\Core\Model\Theme;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Which admin theme Nebula forces onto every adminhtml request.
 *
 * Nebula has to force a theme: its layout, templates and single compiled
 * stylesheet only make sense together, and Magento's own backend theme has no
 * way to opt into them. What it must NOT do is force the exact package theme
 * and nothing else — that is what made a merchant child theme impossible. A
 * theme declaring `<parent>Nebula/backend</parent>` registers, appears in the
 * table, and was then overruled on every request, so theme-level files
 * (root.phtml, the menu, the login shell, app.css) could not be overridden
 * without editing vendor/.
 *
 * So: force a CONFIGURED theme, and only accept one that inherits from
 * Nebula/backend. A descendant brings Nebula's own layout and templates with it
 * through the normal fallback chain, so everything still works; an unrelated
 * theme would not, which is why it is refused rather than trusted.
 *
 * Every failure path returns {@see DEFAULT_PATH}. This runs on the way into
 * `Design::setDesignTheme()`, so returning nothing usable means an admin with no
 * theme at all — a white screen on every page, including the configuration page
 * needed to undo it. A missing theme row, a config read before the table exists
 * (setup:upgrade, di:compile), a parent chain that loops: all of them fall back
 * and log, none of them throw.
 */
class AdminThemeResolver
{
    /** The packaged theme. Also the fallback whenever the configured value cannot be honoured. */
    public const DEFAULT_PATH = ThemeLineage::ROOT_PATH;

    public const CONFIG_PATH = 'nebula/theme/admin_theme';

    private ?string $resolved = null;

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly ThemeLineage $lineage,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * The theme path to apply, e.g. `Nebula/backend` or `Acme/Storefront`.
     *
     * Memoised: `setDesignTheme()` is called more than once per request in some
     * flows, and the descendant check reads the theme table.
     */
    public function resolve(): string
    {
        return $this->resolved ??= $this->determine();
    }

    private function determine(): string
    {
        try {
            $configured = trim((string) $this->scopeConfig->getValue(self::CONFIG_PATH));
        } catch (Throwable $e) {
            // Config is unreadable this early (setup:upgrade before the table exists,
            // a broken connection). Not worth a log line on every request.
            return self::DEFAULT_PATH;
        }

        if ($configured === '' || $configured === self::DEFAULT_PATH) {
            return self::DEFAULT_PATH;
        }

        try {
            if ($this->lineage->isDescendant($configured)) {
                return $configured;
            }

            $this->logger->warning(
                'Nebula: admin theme "' . $configured . '" is not registered or does not inherit from '
                . self::DEFAULT_PATH . '; falling back to the packaged theme.'
            );
        } catch (Throwable $e) {
            $this->logger->warning(
                'Nebula: could not verify admin theme "' . $configured . '"; falling back to the packaged theme. '
                . $e->getMessage()
            );
        }

        return self::DEFAULT_PATH;
    }
}
