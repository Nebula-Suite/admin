#!/bin/bash
# Runs setup:install for this checkout on an empty database. Nothing else touches the
# application before the schema exists, so a class that reads the store or a session while
# it is built shows up here as an install failure.
# Expects WORK, DB_NAME and OS_PREFIX in the environment. The checkout is the repository root.
set -euo pipefail

HERE="$(cd "$(dirname "$0")/.." && pwd)"
SHOP="$WORK/shop"

rm -rf "$WORK"
mkdir -p "$WORK"
composer create-project --repository-url=https://mirror.mage-os.org/ \
    magento/project-community-edition=2.4.9 "$SHOP" \
    --no-install --no-interaction --no-progress --ignore-platform-reqs
# Magento 2.4.9 requires predis ^2.0, whose every release is blocked by advisories
# and which has no fixed 2.x. Ignored by ID so block-insecure stays on for everything else.
# Drop the predis ids once Magento 2.4.10 is out.
composer config -d "$SHOP" --json policy.advisories.ignore-id '["PKSA-f9j7-4qg7-xnh7","PKSA-b567-hr8h-6y87","PKSA-xn7j-m1zk-v6f1","PKSA-hqv4-17sz-1xjt","PKSA-9dc3-9gw5-3ypy","PKSA-b9nx-czcm-7mvn"]'
composer install -d "$SHOP" --no-dev --no-interaction --no-progress --ignore-platform-reqs --prefer-dist
cd "$SHOP"

python3 - "$HERE" <<'PY'
import glob, json, sys
from pathlib import Path

admin = Path(sys.argv[1])
manifest = json.loads((admin / 'composer.json').read_text())
repos = [{'type': 'path', 'url': str(admin), 'options': {'symlink': False, 'versions': {manifest['name']: manifest['version']}}}]
for f in sorted(glob.glob(str(admin / 'src/*/composer.json'))):
    c = json.loads(Path(f).read_text())
    repos.append({'type': 'path', 'url': str(Path(f).parent), 'options': {'symlink': False, 'versions': {c['name']: manifest['version']}}})
c = json.loads(Path('composer.json').read_text())
existing = c.get('repositories', [])
existing = list(existing.values()) if isinstance(existing, dict) else existing
c['repositories'] = repos + existing
Path('composer.json').write_text(json.dumps(c, indent=4))
PY

composer config --no-plugins allow-plugins.cweagans/composer-patches true
composer require --no-plugins nebula/admin --no-interaction --no-progress --ignore-platform-reqs

mariadb -e "DROP DATABASE IF EXISTS \`$DB_NAME\`; CREATE DATABASE \`$DB_NAME\`"
php -d memory_limit=-1 bin/magento --no-interaction setup:install --base-url=http://admin-ci.invalid/ \
    --db-host=localhost --db-name="$DB_NAME" --db-user="$(id -un)" --search-engine=opensearch \
    --opensearch-host=localhost --opensearch-port=9200 --opensearch-index-prefix="$OS_PREFIX" \
    --admin-firstname=CI --admin-lastname=Admin --admin-email=ci@admin-ci.invalid \
    --admin-user=ciadmin --admin-password='Ci-Pass-12345!' --use-rewrites=0 \
    --session-save=files --backend-frontname=admin
php -d memory_limit=-1 bin/magento --no-interaction module:status Nebula_Passkey | grep -q 'Module is enabled' \
    || { echo "::error::Nebula_Passkey is not enabled after the install"; exit 1; }
echo "fresh install: setup:install passed on an empty database"
