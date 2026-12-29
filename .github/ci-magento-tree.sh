#!/bin/bash
# Installs the Magento 2.4.9 code, without a database, into the directory given as $1.
set -euo pipefail

composer create-project --repository-url=https://mirror.mage-os.org/ \
    magento/project-community-edition=2.4.9 "$1" \
    --no-install --no-interaction --no-progress --ignore-platform-reqs
# Magento 2.4.9 requires predis ^2.0, whose every release is blocked by advisories
# and which has no fixed 2.x. Ignored by ID so block-insecure stays on for everything else.
# Drop the predis ids once Magento 2.4.10 is out.
composer config -d "$1" --json policy.advisories.ignore-id '["PKSA-f9j7-4qg7-xnh7","PKSA-b567-hr8h-6y87","PKSA-xn7j-m1zk-v6f1","PKSA-hqv4-17sz-1xjt","PKSA-9dc3-9gw5-3ypy","PKSA-b9nx-czcm-7mvn"]'
composer install -d "$1" --no-dev --no-interaction --no-progress --ignore-platform-reqs --prefer-dist
