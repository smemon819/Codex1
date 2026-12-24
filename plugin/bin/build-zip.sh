#!/usr/bin/env bash
# Puts the engine inside the plugin and makes plugin/dist/phone-advisor.zip.
set -euo pipefail
root="$(cd "$(dirname "$0")/../.." && pwd)"
dist="$root/plugin/dist"
rm -rf "$dist"
mkdir -p "$dist/phone-advisor/engine"
cp -r "$root/plugin/phone-advisor/." "$dist/phone-advisor/"
cp -r "$root/engine/src" "$dist/phone-advisor/engine/src"
cp "$root/engine/data/site.json" "$dist/phone-advisor/phones.json"
(cd "$dist" && python3 -m zipfile -c phone-advisor.zip phone-advisor/)
echo "$dist/phone-advisor.zip"
