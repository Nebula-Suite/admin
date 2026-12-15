<?php

declare(strict_types=1);

namespace Nebula\Component\Model\Diagnostics;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Module\ModuleListInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Finds storefront modules that are installed, active, and quietly doing nothing.
 *
 * WHY THIS EXISTS. Some Nebula storefront features only render if a companion package is installed
 * alongside the theme they run on. Nothing requires it — the theme is additive by design and must
 * run without the companion — so Composer is happy, the module list is happy, the page returns 200,
 * and the feature is simply absent. `nft-pro-gates-nebula-storefront.md` records the session that
 * cost: a Nebula menu that would not appear, diagnosed as a stale bundle and a cache problem before
 * anyone asked whether the package was installed at all.
 *
 * A pairing is expressed as strings and nothing else: module names and a theme code. This class
 * type-hints no Pro class and no theme class, so it is inert on an install that has neither, and
 * naming a package here creates no dependency on it.
 *
 * IT ONLY SPEAKS WHEN ALL THREE ARE TRUE — the theme is active on a store view, at least one
 * dependent module is enabled, and the companion is absent. An install that does not use the theme
 * hears nothing, which is what keeps the check worth reading.
 */
class StorefrontPairingCheck
{
    /** @var array<string, string>|null theme id => theme path, built once */
    private ?array $themeCodes = null;

    /**
     * Deliberately typed loose. A pairing is declared in di.xml, so its shape is whatever the XML
     * says rather than something the type system checked; the reads below stay defensive and a
     * malformed entry is skipped instead of fatalling the command that reports on it.
     *
     * @param array<string, array<string, mixed>> $pairings
     */
    public function __construct(
        private readonly ModuleListInterface $moduleList,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly StoreManagerInterface $storeManager,
        private readonly ResourceConnection $resource,
        private readonly array $pairings = []
    ) {
    }

    /**
     * @return array<int, array{
     *     requires: string, theme: string, stores: string[], enabled: string[], because: string
     * }>
     */
    public function findings(): array
    {
        $findings = [];

        foreach ($this->pairings as $pairing) {
            $requires = (string) ($pairing['requires'] ?? '');
            $theme = (string) ($pairing['theme'] ?? '');

            if ($requires === '' || $theme === '' || $this->moduleList->has($requires)) {
                continue;
            }

            $enabled = array_values(array_filter(
                array_map('strval', $pairing['when'] ?? []),
                fn (string $module): bool => $this->moduleList->has($module)
            ));

            if ($enabled === []) {
                continue;
            }

            $stores = $this->storesUsing($theme);

            if ($stores === []) {
                continue;
            }

            $findings[] = [
                'requires' => $requires,
                'theme' => $theme,
                'stores' => $stores,
                'enabled' => $enabled,
                'because' => (string) ($pairing['because'] ?? ''),
            ];
        }

        return $findings;
    }

    /**
     * Store view codes whose active theme is this one.
     *
     * Per store view rather than per install, because a theme can be active on one view and not
     * another, and "the theme is active" is only true where it is.
     *
     * @return string[]
     */
    private function storesUsing(string $themeCode): array
    {
        $stores = [];

        foreach ($this->storeManager->getStores(false) as $store) {
            $themeId = (string) $this->scopeConfig->getValue(
                'design/theme/theme_id',
                ScopeInterface::SCOPE_STORE,
                $store->getCode()
            );

            if ($themeId === '') {
                continue;
            }

            if ($this->codeFor($themeId) === $themeCode) {
                $stores[] = (string) $store->getCode();
            }
        }

        return $stores;
    }

    /**
     * Theme id to theme path, read straight from the theme table.
     *
     * A PLAIN TABLE READ, and every step down to it was measured rather than assumed.
     * ThemeProviderInterface wants an area code, which `bin/magento` has not set. So does the theme
     * COLLECTION, which hydrates theme models that resolve their own area. Both died with "Area
     * code is not set" the moment a pairing was actually unsatisfied — that is, on exactly the
     * install this check exists to help, and only there: on an install where the companion package
     * is present the pairing short-circuits before any theme is touched, so the command printed a
     * confident OK and the crash was invisible. A diagnostic that only breaks when it has something
     * to say is worse than no diagnostic.
     *
     * Two columns of one table need no area.
     *
     * @return array<string, string>
     */
    private function themeCodes(): array
    {
        if ($this->themeCodes !== null) {
            return $this->themeCodes;
        }

        $this->themeCodes = [];

        try {
            $connection = $this->resource->getConnection();
            $table = $this->resource->getTableName('theme');

            $rows = $connection->fetchAll(
                $connection->select()->from($table, ['theme_id', 'theme_path'])
            );

            foreach ($rows as $row) {
                $this->themeCodes[(string) $row['theme_id']] = (string) $row['theme_path'];
            }
        } catch (\Throwable) {
            // A theme table that will not read is a different problem, and not one this check should
            // turn into a false report about packaging.
            $this->themeCodes = [];
        }

        return $this->themeCodes;
    }

    private function codeFor(string $themeId): string
    {
        return $this->themeCodes()[$themeId] ?? '';
    }
}
