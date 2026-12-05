#!/usr/bin/env bash
#
# Runs the benchmarks on a base and on this checkout, and compares them with compare.php.
#
#   tests/Benchmarks/compare-with.sh [ref] [phpbench options]
#
# The base is a tag, branch or commit, by default the latest tag reachable from HEAD. It is
# checked out into a temporary worktree and runs this checkout's benchmarks, so both sides
# measure the same fixtures. phpbench options, such as --filter or --variant, go to both runs.
# Exits with compare.php's exit code.

set -euo pipefail

root="$(git rev-parse --show-toplevel)"
ref="${1:-$(git -C "$root" describe --tags --abbrev=0)}"
shift || true

tmp="$(mktemp -d)"
cleanup() {
    git -C "$root" worktree remove --force "$tmp/base" 2>/dev/null || true
    rm -rf "$tmp"
}
trap cleanup EXIT

echo "Base: $ref"
git -C "$root" worktree add --quiet --detach "$tmp/base" "$ref"
rm -rf "$tmp/base/tests/Benchmarks"
cp -r "$root/tests/Benchmarks" "$tmp/base/tests/Benchmarks"
cp "$root/phpbench.json" "$tmp/base/phpbench.json"
composer --working-dir="$tmp/base" install --quiet --no-interaction

echo "Benchmarks (base)"
(cd "$tmp/base" && "$(composer config bin-dir)/phpbench" run --progress=none --dump-file="$tmp/base.xml" "$@" >/dev/null)
echo "Benchmarks (head)"
(cd "$root" && "$(composer config bin-dir)/phpbench" run --progress=none --dump-file="$tmp/head.xml" "$@" >/dev/null)

php "$root/tests/Benchmarks/compare.php" "$tmp/base.xml" "$tmp/head.xml"
