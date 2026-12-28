#!/usr/bin/env bash

set -o pipefail

project_dir="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)" || exit 1
cd "$project_dir" || exit 1

php_bin="${PHP_BIN:-php}"

timeout 55 "$php_bin" artisan schedule:run 2>&1 | "$php_bin" deploy/log-scheduler-output.php
