#!/usr/bin/env bash
# Builds the ZIP that goes on a host: the committed code, PHP packages without the development ones, and the
# compiled JavaScript. No .env, uploads or tests are included.
#
#   deploy/build-release.sh            -> storage/app/release/akaunting-fa-<commit>.zip
#
# Needs PHP 8.1-8.3, Composer 2, Node.js 18+ with npm, git, tar and zip on this computer. The host needs none
# of them except PHP.

set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/.."
root="$PWD"

for tool in git php composer node npm tar zip; do
    command -v "$tool" >/dev/null || { echo "Missing: $tool" >&2; exit 1; }
done

[ -z "$(git status --porcelain --untracked-files=no)" ] || echo "Note: uncommitted changes are not in the package." >&2

if [ "${SKIP_JS_BUILD:-0}" != 1 ]; then
    [ -d node_modules ] || npm ci
    # The Mix command line hangs with this toolchain, so webpack runs directly.
    NODE_ENV=production NODE_OPTIONS="${NODE_OPTIONS:---max-old-space-size=6144}" \
        node node_modules/webpack/bin/webpack.js --mode=production \
        --config=node_modules/laravel-mix/setup/webpack.config.js
fi

[ -f public/js/install.min.js ] && [ -f public/mix-manifest.json ] || { echo "public/js is not built." >&2; exit 1; }

commit="$(git rev-parse --short HEAD)"
work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT
package="$work/akaunting-fa"
mkdir "$package"

git archive HEAD app artisan bootstrap composer.json composer.lock config database deploy index.php manifest.json \
    modules overrides public resources routes serviceworker.js storage .env.example .htaccess LICENSE.txt web.config \
    | tar -x -C "$package"

cp -R public/js "$package/public/js"
cp public/mix-manifest.json "$package/public/"

(cd "$package" && composer install --no-dev --prefer-dist --no-interaction --no-scripts --no-progress --optimize-autoloader)

rm -rf "$package"/modules/*/Tests
find "$package" -name .DS_Store -delete
echo "$commit" > "$package/deploy/release.txt"

mkdir -p storage/app/release
zip_file="$root/storage/app/release/akaunting-fa-$commit.zip"
rm -f "$zip_file"
(cd "$package" && zip -qr "$zip_file" .)

echo "Ready: $zip_file ($(du -h "$zip_file" | cut -f1))"
