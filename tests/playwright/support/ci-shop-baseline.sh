#!/usr/bin/env bash
# Keeps the Free CI shop's composer files and module list from drifting with the PRs it tests.
#
#   ci-shop-baseline.sh start   restore the baseline, or take it when there is none or it is stale
#   ci-shop-baseline.sh end     restore the baseline and relink vendor to its lock; a stale baseline is dropped and vendor relinked to the repositories
#
# A job's setup:upgrade registers the modules of the commit under test in app/etc/config.php. The
# next commit may not have them, and the shop then lists modules no linked package declares.
# The baseline lives in the shop, not the runner temp dir, so a killed or cancelled job still
# leaves it for the next job. It may lag behind main: it only misses modules, which setup:upgrade
# adds. Delete var/ci-baseline to have it taken again.
set -euo pipefail

SHOP="${NEBULA_E2E_SHOP_ROOT:?not set}"
BASELINE="$SHOP/var/ci-baseline"

cd "$SHOP"

# Flushes this shop's own Redis cache databases, which only it uses. The console cannot do it when
# a cached command list names a class whose package is gone, which is what a bin/magento call dies on.
flush_cache_databases() {
    php -r '
        $env = require "app/etc/env.php";
        foreach ($env["cache"]["frontend"] as $frontend) {
            echo $frontend["backend_options"]["database"], "\n";
        }
    ' | while read -r DB; do
        redis-cli -n "$DB" flushdb > /dev/null
    done
}

# Generated code and cached config of the previous job outlive its packages, and the console then
# dies on a missing interceptor before setup:upgrade can clear them. Admin Free also ships without UI
# Bridge, and the next composer update unlinks the package, so the module must leave config.php or
# the module check fails. The baseline stays untouched, so a commit that requires the bridge gets it back.
prepare_shop_state() {
    rm -rf generated/code generated/metadata
    flush_cache_databases
    if php -r 'exit(isset(json_decode(file_get_contents("nebula-src/Nebula-Admin/composer.json"), true)["require"]["nebula/module-ui-bridge"]) ? 0 : 1);'; then
        return
    fi
    php -r '
        $config = require "app/etc/config.php";
        unset($config["modules"]["Nebula_UiBridge"]);
        file_put_contents("app/etc/config.php", "<?php\nreturn " . var_export($config, true) . ";\n");
    '
    echo "Dropped Nebula_UiBridge for a commit that does not require it."
}

# A baseline lock that lacks a package its own linked packages now require leaves the shop without
# it after a restore, and every page then fails on the missing class. Only packages the lock installs
# from nebula-src count, so repositories the shop never links cannot make the baseline look stale.
baseline_is_stale() {
    php -r '
        $lock = json_decode(file_get_contents($argv[1] . "/composer.lock"), true);
        $packages = array_merge($lock["packages"], $lock["packages-dev"] ?? []);
        $locked = array_column($packages, null, "name");
        foreach ($packages as $package) {
            $path = $package["dist"]["url"] ?? "";
            $file = "$path/composer.json";
            if (($package["dist"]["type"] ?? "") !== "path" || !is_file($file)) {
                continue;
            }
            foreach (array_keys(json_decode(file_get_contents($file), true)["require"] ?? []) as $name) {
                if (str_contains($name, "/") && !isset($locked[$name])) {
                    fwrite(STDERR, "Baseline lock lacks $name, required by {$package["name"]}.\n");
                    exit(0);
                }
            }
        }
        exit(1);
    ' "$BASELINE"
}

# Drops the baseline and relinks vendor to the repositories as they are now, so the shop never rests
# on a vendor tree older than them. The next start takes a fresh baseline.
retake_baseline() {
    rm -rf "$BASELINE"
    composer update 'nebula/*' --no-scripts --no-interaction --no-progress \
        || echo "::warning::composer update failed while dropping a stale baseline; the next job relinks."
    find vendor/nebula -maxdepth 1 -type l ! -exec test -e {} \; -delete
    echo "Dropped the stale shop baseline; the next start takes it again."
}

restore_files() {
    cp "$BASELINE/composer.json" "$BASELINE/composer.lock" .
    composer config repositories.nebula-admin-src path 'nebula-src/*/src/*'
    cp "$BASELINE/config.php" app/etc/config.php
}

# Keeps the Nebula_ modules a linked package declares, so a module left behind by an earlier
# commit does not enter the baseline.
take() {
    composer update 'nebula/*' --no-scripts --no-interaction --no-progress
    mkdir -p "$BASELINE"
    php -r '
        $config = require "app/etc/config.php";
        $declared = "";
        foreach (glob("vendor/nebula/*/etc/module.xml") as $xml) {
            $declared .= file_get_contents($xml);
        }
        foreach (array_keys($config["modules"]) as $module) {
            if (str_starts_with($module, "Nebula_") && !str_contains($declared, "name=\"$module\"")) {
                unset($config["modules"][$module]);
            }
        }
        file_put_contents($argv[1], "<?php\nreturn " . var_export($config, true) . ";\n");
    ' "$BASELINE/config.php.part"
    cp composer.json composer.lock "$BASELINE/"
    mv "$BASELINE/config.php.part" "$BASELINE/config.php"
    cp "$BASELINE/config.php" app/etc/config.php
    echo "Took the shop baseline."
}

case "${1:-}" in
    start)
        if [ -f "$BASELINE/config.php" ] && baseline_is_stale; then
            rm -rf "$BASELINE"
        fi
        if [ -f "$BASELINE/config.php" ]; then
            restore_files
            prepare_shop_state
            echo "Restored the shop baseline."
        else
            take
            prepare_shop_state
        fi
        ;;
    end)
        if [ -f "$BASELINE/config.php" ] && baseline_is_stale; then
            retake_baseline
        elif [ -f "$BASELINE/config.php" ]; then
            restore_files
            composer install --no-scripts --no-interaction --no-progress \
                || echo "::warning::composer install failed against the baseline; the next job's composer update relinks."
            find vendor/nebula -maxdepth 1 -type l ! -exec test -e {} \; -delete
            echo "Restored the shop baseline."
        fi
        ;;
    *) echo "usage: $0 start|end" >&2; exit 2 ;;
esac
