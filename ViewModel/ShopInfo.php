<?php

declare(strict_types=1);

namespace Nebula\Theme\ViewModel;

use Composer\InstalledVersions;
use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\App\DistributionMetadataInterface;
use Magento\Framework\App\ProductMetadataInterface;
use Magento\Framework\App\State;
use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * Environment/version data for the admin "ShopInfo" footer popover:
 * Magento version, Hyvä Theme Module version, Nebula admin theme version, the
 * running deploy mode (developer / production / default) and where sessions are stored.
 *
 * Versions come from Composer's runtime API. The Nebula package is normally
 * installed from a dev/path repository, so Composer reports "dev-main"; in that
 * case we fall back to the version declared in its composer.json to surface a
 * meaningful number (e.g. 0.8.0).
 */
class ShopInfo implements ArgumentInterface
{
    private const HYVA_PACKAGE = 'hyva-themes/magento2-theme-module';

    /**
     * The Composer package name, which is not the repository name and never was.
     *
     * This read `siteation/m2-nebula` until 2026-08-11 — a repository, never a package. Composer
     * answered "not installed" to it, so `packageVersion()` returned null AND
     * `declaredNebulaVersion()` returned null with it, because both resolve through this same
     * constant. The admin footer therefore reported the version as `dev` on every install that
     * ever ran, including released ones.
     *
     * The fallback is what hid it: a wrong constant and an uninstalled package are
     * indistinguishable here, and the graceful degradation to `dev` looks exactly like a
     * legitimate path install.
     */
    private const NEBULA_PACKAGE = 'nebula/admin';

    /**
     * Where the DECLARED version is read from, which cannot be the package above any more.
     *
     * `nebula/admin` became a metapackage on 2026-08-18, and a metapackage installs
     * no files — so `InstalledVersions::getInstallPath()` answers null for it and the manifest
     * fallback had nothing to open. That fallback exists for path installs, where Composer reports
     * the version as `dev-main`, so losing it would have put the admin footer back to reporting
     * `dev` on every developer install: the exact symptom this constant's neighbour documents,
     * arriving again by a different route.
     *
     * This module is the anchor because it is the one the ViewModel itself ships in, so it cannot
     * be absent while this code is running. Reading a sibling's version is safe rather than
     * approximate: `nebula-gates version-policy` holds every manifest in the repository to one
     * version, and fails the build when two disagree.
     */
    private const NEBULA_VERSION_ANCHOR = 'nebula/module-theme';

    /**
     * How the admin tells you which tier it is running.
     *
     * The metapackage, not a module: it is the thing a store requires to BE Pro, and it stays
     * true as the nine packages behind it are added, renamed or merged — which they were, on
     * 2026-08-18, when nine repositories became one. Anchoring on any individual module would
     * have made the badge a statement about that module rather than about the tier.
     *
     * This is a Composer question, not a code dependency: the free theme asks whether a package
     * is present, exactly as it already asks about Hyva above, and calls nothing in it. Free
     * installs answer "absent" and are labelled Free, which is the point — a screenshot from a
     * free install and one from Pro were previously indistinguishable, and the two get compared
     * constantly while a feature is being placed on one side of the line or the other.
     */
    private const NEBULA_PRO_PACKAGE = 'nebula/pro';

    private ?string $nebulaVersion = null;

    public function __construct(
        private readonly ProductMetadataInterface $productMetadata,
        private readonly State $appState,
        private readonly DeploymentConfig $deploymentConfig,
    ) {
    }

    /**
     * Name of the platform the shop runs on: "Mage-OS" where its distribution metadata
     * is present, otherwise "Magento".
     */
    public function getPlatformName(): string
    {
        if ($this->productMetadata instanceof DistributionMetadataInterface) {
            return (string) $this->productMetadata->getDistributionName();
        }

        return 'Magento';
    }

    /**
     * The platform's own version: Mage-OS's on Mage-OS, Magento's elsewhere.
     */
    public function getPlatformVersion(): string
    {
        if ($this->productMetadata instanceof DistributionMetadataInterface) {
            return (string) $this->productMetadata->getDistributionVersion();
        }

        return (string) $this->productMetadata->getVersion();
    }

    /**
     * Magento version the distribution is built on, or null on plain Magento where
     * the platform version already is that.
     */
    public function getBaseMagentoVersion(): ?string
    {
        return $this->productMetadata instanceof DistributionMetadataInterface
            ? (string) $this->productMetadata->getVersion()
            : null;
    }

    /**
     * @return string|null Hyvä Theme Module version, or null when Hyvä is absent.
     */
    public function getHyvaVersion(): ?string
    {
        return $this->packageVersion(self::HYVA_PACKAGE);
    }

    public function getNebulaVersion(): string
    {
        if ($this->nebulaVersion !== null) {
            return $this->nebulaVersion;
        }

        $version = $this->packageVersion(self::NEBULA_PACKAGE) ?? '';

        // dev/path installs report "dev-main" — prefer the declared version.
        if ($version === '' || str_starts_with($version, 'dev-')) {
            $declared = $this->declaredNebulaVersion();
            if ($declared !== null) {
                $version = $declared;
            }
        }

        return $this->nebulaVersion = ($version === '' ? 'dev' : $version);
    }

    /**
     * Whether the Pro tier is installed.
     */
    public function isPro(): bool
    {
        try {
            return InstalledVersions::isInstalled(self::NEBULA_PRO_PACKAGE);
        } catch (\Throwable) {
            // An unreadable Composer runtime is not evidence of Pro. Understating the tier is the
            // safe direction: a Free badge on a Pro install is a wrong label, a Pro badge on a
            // free one is a wrong sales claim.
            return false;
        }
    }

    /**
     * The tier label shown beside the logo and in the ShopInfo popover.
     */
    public function getEdition(): string
    {
        return $this->isPro() ? 'Pro' : 'Free';
    }

    /**
     * The badge class for the tier.
     *
     * Its own component, not a `.nebula-chip` tone. The chip tones resolve through
     * `--nebula-primary`, and a skin may remap it: measured 2026-08-20, the active skin resolves
     * that token to `#475569`, so the solid tone drew a slate pill on the dark navy sidebar —
     * legible, but reading as a disabled control and near enough to the muted tone that Free and
     * Pro were hard to tell apart. A badge whose only job is to be distinguishable cannot depend
     * on a value a skin is free to change.
     */
    public function getEditionChipModifier(): string
    {
        return $this->isPro() ? 'nebula-edition-badge--pro' : 'nebula-edition-badge--free';
    }

    /**
     * Pro version, or null when Pro is absent.
     */
    public function getProVersion(): ?string
    {
        return $this->packageVersion(self::NEBULA_PRO_PACKAGE);
    }

    /**
     * Raw deploy mode: developer | production | default.
     */
    public function getMode(): string
    {
        try {
            return $this->appState->getMode();
        } catch (\Throwable) {
            return State::MODE_DEFAULT;
        }
    }

    public function getModeLabel(): string
    {
        return ucfirst($this->getMode());
    }

    /**
     * The chip tone for the running deploy mode: production is flagged as an
     * error (a live store), developer as a warning, default/unknown as muted.
     *
     * A tone, not a hue pair. This returned `bg-red-100 text-red-700` and so on,
     * which put a third badge implementation in PHP where no template scan could
     * find it — the same shape as the BadgeRenderer / status_badge / boolean
     * column trio that phase 3 collapsed onto .nebula-chip.
     */
    public function getModeChipModifier(): string
    {
        return match ($this->getMode()) {
            State::MODE_PRODUCTION => 'nebula-chip--error',
            State::MODE_DEVELOPER => 'nebula-chip--warning',
            default => 'nebula-chip--muted',
        };
    }

    /**
     * The session save handler from env.php: `files`, `redis`, `db` or whatever was set.
     *
     * No `session` block means Magento's default, files. Read from the deployment config only,
     * so the footer never opens a connection to find out.
     */
    public function getSessionStorage(): string
    {
        return (string) ($this->deploymentConfig->get('session/save') ?: 'files');
    }

    public function getSessionStorageLabel(): string
    {
        return match ($this->getSessionStorage()) {
            'files' => (string) __('Files'),
            'redis' => $this->isSessionLockingDisabled()
                ? (string) __('Redis')
                : (string) __('Redis, locking'),
            'db' => (string) __('Database'),
            default => $this->getSessionStorage(),
        };
    }

    /**
     * Files sessions in production are flagged; anything else is shown neutral.
     *
     * PHP keeps an exclusive lock on the session file for the whole request, so two requests a
     * page fires together queue behind each other: on a production shop the customer-price
     * request went from about 500 ms alone to 922 to 1114 ms beside customer/section/load.
     * Files also live on one server's disk. On a developer machine
     * files are normal, which is why only production mode warns.
     */
    public function isSessionStorageWarning(): bool
    {
        return $this->getMode() === State::MODE_PRODUCTION && $this->getSessionStorage() === 'files';
    }

    public function getSessionChipModifier(): string
    {
        return $this->isSessionStorageWarning() ? 'nebula-chip--warning' : 'nebula-chip--muted';
    }

    /**
     * Cm_RedisSession locks per request by default too, so "Redis" alone does not mean two
     * requests of one session run side by side.
     */
    private function isSessionLockingDisabled(): bool
    {
        return (bool) $this->deploymentConfig->get('session/redis/disable_locking');
    }

    private function packageVersion(string $package): ?string
    {
        try {
            if (InstalledVersions::isInstalled($package)) {
                $version = InstalledVersions::getPrettyVersion($package);

                return $version !== null && $version !== '' ? $version : null;
            }
        } catch (\Throwable) {
        }

        return null;
    }

    /**
     * Version declared in the Nebula package composer.json.
     */
    private function declaredNebulaVersion(): ?string
    {
        try {
            $path = InstalledVersions::getInstallPath(self::NEBULA_VERSION_ANCHOR);
            if ($path === null) {
                return null;
            }

            $composer = $path . '/composer.json';
            if (!is_file($composer)) {
                return null;
            }

            $data = json_decode((string) file_get_contents($composer), true);

            $release = $data['extra']['nebula-release'] ?? null;

            return is_string($release) && $release !== ''
                ? $release
                : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
