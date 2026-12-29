#!/usr/bin/env bash
#
# What CI blocks a pull request on (.github/workflows/ci.yml), in one command:
#
#     NEBULA_MAGENTO_ROOT=/path/to/magento dev-tools/run-blocking-gates.sh
#
# Keep the two in step. Left to CI, because each needs a throwaway install or another PHP minor:
# fresh install, the no-UI-Bridge composer resolution, the PHP version matrix, and the Playwright
# workflow.
#
# Needs network and git access to the sibling repositories CI checks out.

set -uo pipefail

cd "$(dirname "$0")/.." || exit 2
root="$(pwd -P)"
web="$root/src/theme-adminhtml-nebula/web"

magento="${NEBULA_MAGENTO_ROOT:-}"
if [ ! -d "$magento/vendor/magento/framework" ]; then
    echo "Set NEBULA_MAGENTO_ROOT to an installed Magento; it has no default." >&2
    exit 2
fi
magento="$(cd "$magento" && pwd -P)"
export NEBULA_MAGENTO_ROOT="$magento"

work="$(mktemp -d "${TMPDIR:-/tmp}/nebula-gates.XXXXXX")" || exit 2
trap 'rm -rf "$work"' EXIT

composer install --working-dir="$root/dev-tools" --no-interaction --no-progress --quiet || exit 2
npm --prefix "$web" ci --no-audit --no-fund --loglevel=error || exit 2

# The structural gates read the sibling repositories and resolve XML schemas from a Magento tree
# above the checkout, so they run on a copy laid out as CI lays it out.
structural_tree() {
    local packages="$work/magento/package-source/siteation" cache repo
    cache="${XDG_CACHE_HOME:-$HOME/.cache}/nebula-gates"
    mkdir -p "$packages/Nebula-Admin" "$work/magento/app/etc" "$cache" || return 1
    ln -s "$magento/vendor" "$work/magento/vendor" || return 1
    ln -s "$magento/setup" "$work/magento/setup" || return 1
    git -C "$root" ls-files -z --cached --others --exclude-standard |
        while IFS= read -r -d '' file; do
            [ -e "$root/$file" ] && printf '%s\0' "$file"
        done |
        rsync -a --from0 --files-from=- "$root/" "$packages/Nebula-Admin/" || return 1
    # A repository of its own, so the gates that read tracked files also see files not yet added.
    git -C "$packages/Nebula-Admin" init --quiet &&
        git -C "$packages/Nebula-Admin" remote add origin "$(git -C "$root" remote get-url origin)" &&
        git -C "$packages/Nebula-Admin" add --all --force &&
        git -C "$packages/Nebula-Admin" -c user.name=gates -c user.email=gates@localhost \
            -c commit.gpgsign=false -c core.hooksPath=/dev/null commit --quiet --message=gates || return 1
    for repo in nebula-pro nebula-storefront docs-nebula-development; do
        [ -d "$cache/$repo/.git" ] ||
            git clone --quiet --depth 1 "https://github.com/Nebula-Suite/$repo.git" "$cache/$repo" || return 1
        git -C "$cache/$repo" fetch --quiet --depth 1 origin main || return 1
        git -C "$cache/$repo" checkout --quiet --force --detach FETCH_HEAD || return 1
        git -C "$cache/$repo" clean -ffdxq || return 1
        cp -R "$cache/$repo" "$packages/$repo" || return 1
    done
}

structural_gates() {
    structural_tree || return 1
    cd "$work/magento/package-source/siteation/Nebula-Admin" || return 1
    mkdir -p dev-tools/vendor/nebula
    ln -s ../../shared dev-tools/vendor/nebula/dev-tools
    python3 dev-tools/run-shared-gates.py --fail-on-unexpected-skip --fail-on-partial
}

manifests() {
    local status=0 manifest
    composer validate --no-check-all --no-check-version --strict --quiet || status=1
    php -l registration.php >/dev/null || status=1
    for manifest in src/*/composer.json; do
        composer validate --no-check-all --no-check-version --strict --quiet "$manifest" || status=1
    done
    return "$status"
}

module_deps() {
    mkdir -p "$work/deps" || return 1
    python3 - "$work/deps" "$magento" <<'PY' || return 1
import glob, json, sys
installed = {p['name'] for p in json.load(open(sys.argv[2] + '/vendor/composer/installed.json'))['packages']}
require = {}
for path in glob.glob('src/*/composer.json'):
    for name, constraint in json.load(open(path)).get('require', {}).items():
        if name == 'php' or name.startswith(('ext-', 'lib-', 'magento/', 'mage-os/', 'nebula/')):
            continue
        if name not in installed:
            require[name] = constraint
json.dump({'name': 'nebula/ci-module-deps', 'require': require}, open(sys.argv[1] + '/composer.json', 'w'))
PY
    composer install --working-dir="$work/deps" --no-interaction --no-progress --no-scripts --quiet
}

phpstan() {
    printf 'includes:\n    - %s/phpstan.neon.dist\n\nparameters:\n    magento:\n        magentoRoot: %s\n    bootstrapFiles:\n        - %s\n' \
        "$root" "$magento" "$work/deps/vendor/autoload.php" > "$work/phpstan.neon"
    dev-tools/vendor/bin/phpstan analyse --configuration "$work/phpstan.neon" --memory-limit=2G --no-progress
}

# Plain strings rather than arrays: macOS ships bash 3.2, where an empty array is unset under -u.
failed=''
passed=''

run() {
    local name="$1"; shift
    printf '\n=== %s ===\n' "$name"
    if ( "$@" ); then
        passed="$passed  pass  $name\n"
    else
        failed="$failed  FAIL  $name\n"
    fi
}

run "composer manifests" manifests
run "release package contract" python3 dev-tools/check-release.py
run "structural gates" structural_gates
run "roles gate guards" bash tests/playwright/run-roles-gate-selftest.sh
run "phpcs" dev-tools/vendor/bin/phpcs
run "module dependencies" module_deps
run "phpstan" phpstan
run "phpunit unit" php -d memory_limit=2G -d auto_prepend_file="$work/deps/vendor/autoload.php" \
    dev-tools/vendor/bin/phpunit --testsuite unit --display-skipped
run "npm audit" npm --prefix "$web" audit --omit=dev --audit-level=moderate
run "typecheck" npm --prefix "$web" run --silent typecheck
run "vitest" npm --prefix "$web" test --silent
run "built assets" npm --prefix "$web" run --silent check:assets
run "stylelint" npm --prefix "$web" run --silent lint:css

printf '\n=== blocking checks ===\n'
printf '%b%b' "$passed" "$failed"
[ -z "$failed" ]
