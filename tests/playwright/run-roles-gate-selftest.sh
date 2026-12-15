#!/usr/bin/env bash
#
# Known-answer tests for the roles gate's guards, driven against a stubbed `mage`.
#
# The guards exist because a killed run poisons the next run's baseline and every restore proof
# after that is accurate and useless (see the header of run-roles-gate.sh). A guard that fails
# closed is only worth having if it actually fires, and the one thing a shell script's error paths
# reliably attract is nobody ever running them.
#
# So each case here builds a fake install state, runs the real gate with GATE_CHECK_ONLY set, and
# asserts on the exit code and the message. No Magento, no browser, about a second.
#
#     tests/playwright/run-roles-gate-selftest.sh
set -uo pipefail

readonly HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
readonly GATE="${HERE}/run-roles-gate.sh"

# The gate walks up for a Magento root, so the fixture has to look like one from where it runs.
WORK="$(mktemp -d)"
trap 'rm -rf "${WORK}"' EXIT

mkdir -p "${WORK}/app/etc" "${WORK}/var" "${WORK}/bin" "${WORK}/tests/playwright" \
    "${WORK}/vendor/qoliber/module-x/Vendor/NebulaPasskey/etc"
: > "${WORK}/app/etc/env.php"
cp "${GATE}" "${WORK}/tests/playwright/run-roles-gate.sh"
chmod +x "${WORK}/tests/playwright/run-roles-gate.sh"

cat > "${WORK}/vendor/qoliber/module-x/Vendor/NebulaPasskey/etc/config.xml" <<'XML'
<config><default><twofactorauth><general>
    <force_providers>google,nebula_passkey</force_providers>
</general></twofactorauth></default></config>
XML

pass=0
fail=0

# A stubbed `mage`, written per case: it answers config:show and module:status from the environment
# and records every config:set so a test can assert what was written.
make_mage() {
    cat > "${WORK}/bin/mage" <<'STUB'
#!/usr/bin/env bash
case "$1 $2" in
    "config:show admin/security/use_form_key") echo "${STUB_SECRET_KEY:-1}" ;;
    "config:show twofactorauth/general/force_providers")
        if [ "${STUB_PROVIDERS_MISSING:-0}" = "1" ]; then
            echo "The \"twofactorauth/general/force_providers\" path doesn't exist. Verify and try again."
        else
            echo "${STUB_PROVIDERS}"
        fi
        ;;
    "module:status Nebula_Passkey")
        [ "${STUB_PASSKEY_ENABLED:-1}" = "1" ] && echo "Nebula_Passkey : Module is enabled" \
            || echo "Nebula_Passkey : Module is disabled"
        ;;
    "config:set "*) printf '%s\n' "$*" >> "${STUB_WRITES}" ;;
    "cache:clean "*) : ;;
esac
STUB
    chmod +x "${WORK}/bin/mage"
}

run_gate() {
    STUB_WRITES="${WORK}/writes.log"
    : > "${STUB_WRITES}"
    export STUB_WRITES
    PATH="${WORK}/bin:${PATH}" GATE_CHECK_ONLY=1 \
        bash "${WORK}/tests/playwright/run-roles-gate.sh" 2>&1
}

check() {
    local name="$1" expected_status="$2" expected_text="$3" output status
    output="$(run_gate)"
    status=$?

    if [ "${status}" -eq "${expected_status}" ] && printf '%s' "${output}" | grep -q "${expected_text}"; then
        printf '  ok    %s\n' "${name}"
        pass=$((pass + 1))
    else
        printf '  FAIL  %s\n     wanted exit %s containing "%s"\n     got exit %s:\n%s\n' \
            "${name}" "${expected_status}" "${expected_text}" "${status}" "${output}"
        fail=$((fail + 1))
    fi
}

printf 'Roles gate guards\n'

# 1. An older Nebula_Passkey ships a `google,nebula_passkey` default, so a found `google` could be
#    a deliberate setting or the leftovers of a dead run. The provenance is unknowable, so it stops.
make_mage
export STUB_PROVIDERS='google' STUB_PASSKEY_ENABLED=1 STUB_PROVIDERS_MISSING=0
rm -f "${WORK}/var/nebula-roles-gate.window"
check 'refuses when the value found is indistinguishable from its own' 1 'which is exactly what this script writes'

# 2. Current Nebula_Passkey ships no default, so a found `google` is somebody's real setting.
cat > "${WORK}/vendor/qoliber/module-x/Vendor/NebulaPasskey/etc/config.xml" <<'XML'
<config><default/></config>
XML
check 'accepts a saved google when no module default ships' 0 'Guards passed'

# 3. The healthy case: the module default is in place, so the guards pass and nothing is written.
export STUB_PROVIDERS='google,nebula_passkey' STUB_PASSKEY_ENABLED=1
check 'passes on the module default' 0 'Guards passed'
if [ -s "${WORK}/writes.log" ]; then
    printf '  FAIL  a passing check wrote configuration:\n%s\n' "$(cat "${WORK}/writes.log")"
    fail=$((fail + 1))
else
    printf '  ok    a passing check writes nothing\n'
    pass=$((pass + 1))
fi

# 4. No stored row at all is not a poisoned baseline, it is an install on its default.
export STUB_PROVIDERS_MISSING=1
check 'passes when the setting has no stored row' 0 'Guards passed'
export STUB_PROVIDERS_MISSING=0

# 5. A breadcrumb from a dead run is recovered from, not inherited.
export STUB_PROVIDERS='google,nebula_passkey'
cat > "${WORK}/var/nebula-roles-gate.window" <<'CRUMB'
pid=999999
started=2026-09-18T21:10:00Z
use_form_key=1
force_providers=google,nebula_passkey
CRUMB
output="$(run_gate)"
if printf '%s' "${output}" | grep -q 'A previous run died inside its window' \
    && grep -q 'config:set twofactorauth/general/force_providers google,nebula_passkey' "${WORK}/writes.log" \
    && [ ! -f "${WORK}/var/nebula-roles-gate.window" ]; then
    printf '  ok    recovers from a dead run breadcrumb and clears it\n'
    pass=$((pass + 1))
else
    printf '  FAIL  breadcrumb recovery\n%s\n     writes: %s\n' "${output}" "$(cat "${WORK}/writes.log")"
    fail=$((fail + 1))
fi

# 6. A breadcrumb whose pid is alive means a second run is inside its window right now.
cat > "${WORK}/var/nebula-roles-gate.window" <<CRUMB
pid=$$
started=2026-09-19T11:00:00Z
use_form_key=1
force_providers=google,nebula_passkey
CRUMB
check 'refuses while another run holds the window' 1 'is inside its window right now'
rm -f "${WORK}/var/nebula-roles-gate.window"

printf '\n%d passed, %d failed\n' "${pass}" "${fail}"
[ "${fail}" -eq 0 ]
