#!/usr/bin/env bash
# Runs the whole test suite in parallel parts (same tests as `make test`): make test-parallel [parts=6]
# The test files are dealt out to the parts, so new ones are always included; evenly by the time each took in the last
# run (var/test-durations.txt; the first run is less balanced). Every part has its own test database
# (TEST_TOKEN, see config/packages/doctrine.yaml), cache (e.g. rate limits) and upload folder; all removed at the end.
set -euo pipefail
cd "$(dirname "$0")/.."

parts=${1:-6}
[[ $parts =~ ^[1-9][0-9]*$ ]] || { echo "Usage: $0 [parts]" >&2; exit 2; }
run=_p$$
logs=$(mktemp -d)
durations=var/test-durations.txt

cleanup() {
    trap '' INT TERM
    # When interrupted, this run's tests still run in the container: stop them, then remove what they used.
    docker compose exec -T php sh -c '
        pids=$(grep -l "$0/" /proc/[0-9]*/cmdline 2> /dev/null | cut -d/ -f3 | grep -vx "$$")
        [ -z "$pids" ] || { kill $pids; sleep 1; kill -9 $pids; }
        rm -rf "$0" "/app/var/test$1"_*
    ' "/tmp/ttdb$run" "$run" < /dev/null > /dev/null 2>&1 || true
    for ((i = 0; i < parts; i++)); do
        docker compose exec -T database dropdb -U app --if-exists --force "app_test${run}_$i" < /dev/null > /dev/null 2>&1 || true
    done
    rm -rf "$logs"
}
trap cleanup EXIT
trap 'exit 130' INT TERM

# "<part> <file>" per line: the slowest first, each to the part with the least to do so far (unknown: 1 second).
[[ -f $durations ]] || : > "$durations"
find tests -name '*Test.php' | sort > "$logs/all"
awk 'FILENAME == ARGV[1] { time[$2] = $1; next } { print ($1 in time ? time[$1] : 1), $1 }' "$durations" "$logs/all" \
    | LC_ALL=C sort -k1,1nr -k2 \
    | LC_ALL=C awk -v parts="$parts" '{
        least = 0
        for (i = 1; i < parts; i++) if (sum[i] + 0 < sum[least] + 0) least = i
        sum[least] += $1
        print least, $2
    }' > "$logs/files"
cut -d' ' -f2 "$logs/files" | sort | cmp -s - "$logs/all" && [[ -s $logs/all ]] \
    || { echo 'Not every test file was assigned to a part.' >&2; exit 1; }
docker compose exec -T php mkdir -p "/tmp/ttdb$run" < /dev/null

pids=()
for ((i = 0; i < parts; i++)); do
    mapfile -t part < <(awk -v part="$i" '$1 == part { print $2 }' "$logs/files")
    [[ ${#part[@]} -gt 0 ]] || continue
    docker compose exec -T -e TEST_TOKEN="${run}_$i" \
        -e APP_CACHE_DIR="/tmp/ttdb$run/$i/cache" -e APP_SHARE_DIR="/tmp/ttdb$run/$i/share" \
        php vendor/bin/phpunit --do-not-record-test-run-history --colors=never \
        --log-junit="/tmp/ttdb$run/$i.xml" "${part[@]}" < /dev/null > "$logs/$i" 2>&1 &
    pids[i]=$!
done

failed=0
for i in "${!pids[@]}"; do
    if wait "${pids[i]}"; then
        echo "Part $((i + 1)): $(grep -E '^(OK|Tests:)' "$logs/$i" | tr '\n' ' ')"
    else
        failed=1
        echo "Part $((i + 1)) FAILED:"
        cat "$logs/$i"
    fi
done

if [[ $failed -eq 0 ]]; then
    docker compose exec -T php sh -c "cat /tmp/ttdb$run/*.xml" < /dev/null \
        | sed -nE 's#.*<testsuite [^>]*file="/app/(tests/[^"]+)"[^>]* time="([0-9.]+)".*#\2 \1#p' \
        | LC_ALL=C awk '$1 > time[$2] { time[$2] = $1 } END { for (file in time) print time[file], file }' > "$logs/durations"
    [[ ! -s $logs/durations ]] || cp "$logs/durations" "$durations"
fi

exit $failed
