#!/usr/bin/env bash
set -euo pipefail
root="$(cd "$(dirname "$0")/../.." && pwd)"
work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT
mkdir -p "$work/bin" "$work/status"

cat >"$work/bin/apt-get" <<'MOCK'
#!/usr/bin/env bash
if [[ "$1" == update ]]; then
    case "${APT_MODE:-ok}" in
        partial) echo "W: Some index files failed to download." ;;
        fail) exit 1 ;;
        timeout) sleep 2 ;;
        delayed)
            touch "$TEST_WORK/apt-running"
            for ((i = 0; i < 250; i++)); do
                [[ -f "$TEST_WORK/release-apt" ]] && exit 0
                sleep 0.02
            done
            exit 1
            ;;
    esac
    exit 0
fi
[[ "${APT_MODE:-ok}" == empty ]] || echo "Inst nginx [1.0] (1.1 repo)"
MOCK
cat >"$work/bin/apt" <<'MOCK'
#!/usr/bin/env bash
[[ "${APT_MODE:-ok}" == list-fail ]] && exit 1
echo "Listing..."
[[ "${APT_MODE:-ok}" == empty ]] || echo "nginx/noble 1.1 amd64 [upgradable from: 1.0]"
MOCK
cat >"$work/bin/apt-cache" <<'MOCK'
#!/usr/bin/env bash
[[ "${APT_MODE:-ok}" == policy-fail ]] && exit 1
printf "Installed: 1.0\nCandidate: 1.1\n"
MOCK
cat >"$work/bin/apt-mark" <<'MOCK'
#!/usr/bin/env bash
[[ "${APT_MODE:-ok}" == hold-fail ]] && exit 1
echo nginx
MOCK
chmod +x "$work/bin/"*

run() {
    PATH="$work/bin:$PATH" TEST_WORK="$work" SERVER_MAINTENANCE_STATUS_DIR="$work/status" \
        SERVER_MAINTENANCE_READ_GROUP=root SERVER_MAINTENANCE_LOCK_FILE="$work/lock" \
        SERVER_MAINTENANCE_APT_TIMEOUT="${TEST_APT_TIMEOUT:-1}" bash "$root/scripts/server-maintenance-collect.sh"
}
status="$work/status/status.json"
error="$work/status/status.error.json"
run
python3 - "$status" <<'PY'
import json, sys
with open(sys.argv[1]) as file:
    status = json.load(file)
assert status['status'] == 'ok'
assert status['packages'][0]['held']
assert status['packages'][0]['candidate_version'] == '1.1'
PY
test "$(stat -c '%U:%G %a' "$status")" = 'root:root 640'
good="$(sha256sum "$status")"
for mode in partial fail timeout list-fail hold-fail policy-fail; do
    if APT_MODE="$mode" run; then exit 1; fi
    test "$(stat -c '%U:%G %a' "$error")" = 'root:root 640'
    test "$good" = "$(sha256sum "$status")"
done

TEST_APT_TIMEOUT=5 APT_MODE=delayed run &
collector_pid=$!
for ((i = 0; i < 100; i++)); do
    [[ -f "$work/apt-running" ]] && break
    sleep 0.02
done
test -f "$work/apt-running"
test "$good" = "$(sha256sum "$status")"
APT_MODE=empty run
test "$good" = "$(sha256sum "$status")"
touch "$work/release-apt"
wait "$collector_pid"
test ! -f "$error"

APT_MODE=empty run
python3 - "$status" <<'PY'
import json, sys
with open(sys.argv[1]) as file:
    status = json.load(file)
assert status['status'] == 'ok'
assert status['packages'] == []
PY
