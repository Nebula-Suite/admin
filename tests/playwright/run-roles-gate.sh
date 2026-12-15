#!/usr/bin/env bash
#
# The roles gate, end to end, on an install that enforces two-step and signs admin URLs.
#
# The suite needs two settings changed, both on the owner's pre-approved list
# (handover/WORKING-AGREEMENT.md). That list comes with conditions, and this script exists so they
# are met by the script rather than by whoever remembers:
#
#   * read the current values FIRST and print them into this run's output, not from memory
#   * restore in a trap, so a failing suite still puts them back
#   * prove the restore twice: the stored value read back, AND the behaviour it controls
#
# Usage, from the Magento root, holding the store lock:
#
#     package-source/worktrees/<lane>/Nebula-Admin/tests/playwright/run-roles-gate.sh
#
# It generates both secrets itself. Neither is echoed, and neither is written anywhere but the
# environment of this process.
#
# WHAT A RESTORE PROOF CANNOT SEE, AND WHY THIS SCRIPT NOW REFUSES TO START SOMETIMES
#
# The owner was locked out of the admin on 2026-09-19 by `twofactorauth/general/force_providers`
# holding plain `google`: the passkey option disappears and every login is trapped in the Google
# Authenticator setup. That is the value THIS SCRIPT WRITES while it runs, on purpose, because a
# headless browser cannot answer a passkey challenge.
#
# Five runs of this gate on 2026-09-18 read that value as already present, wrote it, restored it,
# and proved the restore twice. Every one of those proofs was correct. **A restore proof answers
# "did I put back what I found"; it cannot answer "was what I found sane."** So one run that dies
# between the write and the trap — SIGKILL, a closed terminal, a sleeping machine, none of which
# run an EXIT trap — leaves the lockout value behind, and every later run adopts it as its baseline
# and faithfully restores it. The damage propagates wearing green proofs.
#
# Two guards, all failing closed, because the failure they prevent is silent and the inconvenience
# they cause is not:
#
#   1. Leave a breadcrumb before the first write and remove it in the trap. A run that finds one
#      knows a previous run died mid-window, and restores from it instead of inheriting its mess.
#   2. Refuse when what was found is byte-identical to what this script writes and an installed
#      module default disagrees (an older Nebula_Passkey shipped `google,nebula_passkey`), because
#      that provenance is genuinely ambiguous. Guessing either way rewrites somebody's
#      configuration silently, which is the class of damage being fixed.
#
# A saved `google` is no longer refused on its own. Nebula sets no default for the field now, so
# `google` is a legitimate setting wherever no older module default is installed.
#
# Every window tool that writes a setting and restores it has the same hole. This one is only the
# one that got caught.
#
# THE SETTING NAME IS A TRAP. Admin URL secret keys live at `admin/security/use_form_key`, labelled
# "Add Secret Key to URLs" and backed by `Magento\Config\Model\Config\Backend\Admin\Usesecretkey`
# (`Magento\Backend\Model\Url::XML_PATH_USE_SECURE_KEY`). There is no `admin/security/use_secret_key`
# path in Magento. Renaming it to the spelling that matches its label is the correction a careful
# reader makes; `config:set` then fails, and a restore written against it is a silent no-op that
# leaves the install unsigned. It was renamed here once, on 2026-09-18, and caught before it ran.
set -uo pipefail

readonly REPO="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
readonly PW="${REPO}/tests/playwright"

# The Magento root, found by walking up for the marker rather than by counting `..` segments: the
# worktree convention is three levels under package-source and the main checkout is two, so a
# fixed count is right in one layout and silently wrong in the other.
MAGENTO_ROOT="${REPO}"
while [ "${MAGENTO_ROOT}" != "/" ] && [ ! -f "${MAGENTO_ROOT}/app/etc/env.php" ]; do
    MAGENTO_ROOT="$(dirname "${MAGENTO_ROOT}")"
done
[ -f "${MAGENTO_ROOT}/app/etc/env.php" ] || { echo "No Magento root above ${REPO}"; exit 1; }
cd "${MAGENTO_ROOT}" || exit 1

say() { printf '\n== %s\n' "$*"; }

# `config:show` prints an error to stdout when a path has no stored row, so "no row" and "a value"
# have to be told apart here rather than trusted as a value. A path with no row is on its default,
# and bin/magento has no way to delete a row, so restoring one means writing the default back and
# saying so.
read_setting() {
    local raw
    raw="$(mage config:show "$1" 2>&1 | tail -1)"
    case "${raw}" in
        *"doesn't exist"*) printf '%s' '<no stored row, on default>' ;;
        *) printf '%s' "${raw}" ;;
    esac
}

readonly BREADCRUMB="${MAGENTO_ROOT}/var/nebula-roles-gate.window"

# What this script writes into force_providers while it runs, and the value that locks passkey
# users out if it is left behind. Named once so the guards below compare against the real thing.
readonly WINDOW_PROVIDERS='google'

module_is_enabled() {
    mage module:status "$1" 2>&1 | grep -q 'Module is enabled'
}

# The shipped default for force_providers, read from config.xml rather than assumed: the passkey
# module sets `google,nebula_passkey`, and an install without that module has Magento's empty
# default. Grep rather than a Magento command, because `config:show` reports the effective value and
# what is wanted here is what the code ships.
module_default_providers() {
    local file
    file="$(find "${MAGENTO_ROOT}/vendor" "${MAGENTO_ROOT}/package-source" -name config.xml -path '*NebulaPasskey*' 2>/dev/null | head -1)"
    [ -n "${file}" ] || { printf ''; return; }
    sed -n 's@.*<force_providers>\(.*\)</force_providers>.*@\1@p' "${file}" | head -1
}

# --- Guard 2, first: did a previous run die inside its window? --------------------------------
recover_from_breadcrumb() {
    [ -f "${BREADCRUMB}" ] || return 0

    local dead_pid dead_started dead_secret dead_providers
    dead_pid="$(sed -n 's/^pid=//p' "${BREADCRUMB}")"
    dead_started="$(sed -n 's/^started=//p' "${BREADCRUMB}")"
    dead_secret="$(sed -n 's/^use_form_key=//p' "${BREADCRUMB}")"
    dead_providers="$(sed -n 's/^force_providers=//p' "${BREADCRUMB}")"

    if [ -n "${dead_pid}" ] && kill -0 "${dead_pid}" 2>/dev/null; then
        printf '\nREFUSING: another roles gate (pid %s, started %s) is inside its window right now.\n' \
            "${dead_pid}" "${dead_started}"
        printf 'Two runs sharing one install would each restore the other every value.\n'
        exit 1
    fi

    say "A previous run died inside its window"
    printf '  pid %s, started %s, never reached its restore.\n' "${dead_pid}" "${dead_started}"
    printf '  Restoring what IT found, not what it left:\n'
    printf '    admin/security/use_form_key        = %s\n' "${dead_secret}"
    printf '    twofactorauth/general/force_providers = %s\n' "${dead_providers}"

    [ "${dead_secret}" = '<no stored row, on default>' ] || mage config:set admin/security/use_form_key "${dead_secret}" >/dev/null
    if [ "${dead_providers}" = '<no stored row, on default>' ]; then
        mage config:set twofactorauth/general/force_providers "" >/dev/null
    else
        mage config:set twofactorauth/general/force_providers "${dead_providers}" >/dev/null
    fi
    mage cache:clean config >/dev/null
    rm -f "${BREADCRUMB}"
}

# --- Guard 2: is the value found indistinguishable from what this script writes? ---------------
refuse_ambiguous_provenance() {
    local found="$1" default
    default="$(module_default_providers)"

    [ "${found}" = "${WINDOW_PROVIDERS}" ] || return 0
    [ -n "${default}" ] && [ "${default}" != "${WINDOW_PROVIDERS}" ] || return 0

    printf '\nREFUSING: force_providers is "%s", which is exactly what this script writes while it\n' "${found}"
    printf 'runs, and the module default is "%s". There is no way to tell a deliberate setting from\n' "${default}"
    printf 'the leftovers of a run that died, and guessing rewrites somebody configuration silently\n'
    printf 'in whichever direction is wrong.\n\n'
    printf 'Decide it by hand, then run again:\n\n'
    printf '    mage config:set twofactorauth/general/force_providers %s   # or the value you meant\n' "${default}"
    printf '    mage cache:clean config\n'
    exit 1
}

recover_from_breadcrumb

say "Settings as found, before anything is changed"
BEFORE_SECRET_KEY="$(read_setting admin/security/use_form_key)"
BEFORE_PROVIDERS="$(read_setting twofactorauth/general/force_providers)"
printf '  admin/security/use_form_key        = %s\n' "${BEFORE_SECRET_KEY}"
printf '  twofactorauth/general/force_providers = %s\n' "${BEFORE_PROVIDERS}"

refuse_ambiguous_provenance "${BEFORE_PROVIDERS}"

# GATE_CHECK_ONLY runs every guard and stops before the first write. It is what the selftest
# drives, and it answers "is this install safe for the gate right now" without opening a window.
if [ -n "${GATE_CHECK_ONLY:-}" ]; then
    say "Guards passed; GATE_CHECK_ONLY is set, so nothing was written"
    exit 0
fi

# The breadcrumb goes down BEFORE the first write, which is the only ordering that helps: written
# after, it would be missing for exactly the run that dies early.
mkdir -p "$(dirname "${BREADCRUMB}")"
{
    printf 'pid=%s\n' "$$"
    printf 'started=%s\n' "$(date -u +%Y-%m-%dT%H:%M:%SZ)"
    printf 'use_form_key=%s\n' "${BEFORE_SECRET_KEY}"
    printf 'force_providers=%s\n' "${BEFORE_PROVIDERS}"
} > "${BREADCRUMB}"

restore() {
    local status=$?

    say "Restoring, whatever the suite did"
    if [ "${BEFORE_SECRET_KEY}" = '<no stored row, on default>' ]; then
        mage config:set admin/security/use_form_key 1 >/dev/null
        printf '  use_form_key had no stored row; wrote the default 1 back, so a row now exists\n'
    else
        mage config:set admin/security/use_form_key "${BEFORE_SECRET_KEY}" >/dev/null
    fi

    if [ "${BEFORE_PROVIDERS}" = '<no stored row, on default>' ]; then
        printf '  force_providers had no stored row; leaving the row this run created empty\n'
        mage config:set twofactorauth/general/force_providers "" >/dev/null
    else
        mage config:set twofactorauth/general/force_providers "${BEFORE_PROVIDERS}" >/dev/null
    fi
    mage cache:clean config >/dev/null

    php "${PW}/fixtures/teardown-roles.php" || printf '  TEARDOWN FAILED — demo users may still exist\n'

    say "Proof 1 of 2: the stored values, read back"
    printf '  admin/security/use_form_key        = %s\n' "$(read_setting admin/security/use_form_key)"
    printf '  twofactorauth/general/force_providers = %s\n' "$(read_setting twofactorauth/general/force_providers)"

    # Proof 2 is the behaviour, not the row. A restored value that the config cache has not picked
    # up leaves the install behaving as the suite left it, which is the failure this catches: with
    # secret keys back on, an admin URL built without a key must NOT be served.
    say "Proof 2 of 2: the behaviour the setting controls"
    local landed
    landed="$(php "${PW}/fixtures/probe-secret-key.php" 2>&1 | tail -1)"
    printf '  %s\n' "${landed}"

    # Last, after the proofs: while this file exists the window is open as far as the next run is
    # concerned, and a restore that has not been proved yet is not a closed window.
    rm -f "${BREADCRUMB}"

    exit "${status}"
}
trap restore EXIT

say "Changing the two settings on the pre-approved list"
mage config:set twofactorauth/general/force_providers google >/dev/null
mage config:set admin/security/use_form_key 0 >/dev/null
mage cache:clean config >/dev/null
printf '  force_providers = google, use_form_key (secret keys) = 0\n'

# Setting the row is not the same as the install behaving that way, and the setup half needs that
# distinction as much as the restore does. A worker still answering with keys on redirects the
# browser mid-navigation, which Playwright reports as net::ERR_ABORTED on a URL that curl serves
# 200 — a failure that reads as a broken route rather than as a setting that has not landed yet.
say "Waiting until the install actually stops signing admin URLs"
for _ in $(seq 1 30); do
    if ! php "${PW}/fixtures/probe-secret-key.php" >/dev/null 2>&1; then
        printf '  the URL builder now returns unsigned admin URLs\n'
        break
    fi
    sleep 2
done
if php "${PW}/fixtures/probe-secret-key.php" >/dev/null 2>&1; then
    printf '  GIVING UP: admin URLs are still signed after 60s, so no denial below could mean anything\n'
    exit 1
fi

export NEBULA_DEMO_PASSWORD="$(openssl rand -base64 18)Aa1"
export NEBULA_DEMO_TOTP_SECRET="$(LC_ALL=C tr -dc 'A-Z2-7' </dev/urandom | head -c 32)"

say "Seeding the demo roles"
php "${PW}/fixtures/seed-roles.php" || exit 1

# GATE_GREP narrows the run. The names are listed first either way, because a --grep returns
# exactly the count you predicted when it is wrong: the selector and the prediction come from one
# belief about what is in the file.
# Expanded as ${GREP_ARGS[@]+...} below: under `set -u`, bash 3.2 (which is what macOS ships)
# treats an empty array as unbound, so the plain expansion aborted the script BETWEEN the seed and
# the tests. The run then restored cleanly and reported nothing, which looks like a suite that
# found nothing rather than one that never started.
GREP_ARGS=()
[ -n "${GATE_GREP:-}" ] && GREP_ARGS=(--grep "${GATE_GREP}")

say "The test names this run will execute, before it executes them"
(cd "${PW}" && npx playwright test --project=roles ${GREP_ARGS[@]+"${GREP_ARGS[@]}"} --list)

# ONE WORKER, and it is not about speed. Magento's `admin/security/admin_account_sharing` defaults
# to 0, so signing in as a user terminates that user's other sessions. Playwright's default worker
# count runs the two role files at once, both of which open with a `demo.developer` sign-in, and
# each kills the other: two tests fail on a redirect to `tfa/auth/login` that reads exactly like a
# permission defect in the role being tested. Measured 2026-09-18, two workers, both reds gone at
# one.
say "Running the roles gate"
(cd "${PW}" && npx playwright test --project=roles ${GREP_ARGS[@]+"${GREP_ARGS[@]}"} --workers=1 --reporter=list)
