#!/usr/bin/env bash
# Makes plugin/dist/phone-advisor.zip from the plugin, the engine and the checked phones. It writes the zip directly and deletes nothing.
set -euo pipefail
root="$(cd "$(dirname "$0")/../.." && pwd)"
mkdir -p "$root/plugin/dist"
python3 - "$root" <<'PY'
import pathlib, sys, zipfile
root = pathlib.Path(sys.argv[1])
target = root / 'plugin/dist/phone-advisor.zip'
parts = [(root / 'plugin/phone-advisor', ''), (root / 'engine/src', 'engine/src/')]
with zipfile.ZipFile(target, 'w', zipfile.ZIP_DEFLATED) as out:
    for folder, place in parts:
        for file in sorted(p for p in folder.rglob('*') if p.is_file()):
            out.write(file, f'phone-advisor/{place}{file.relative_to(folder).as_posix()}')
    out.write(root / 'engine/data/site.json', 'phone-advisor/phones.json')
print(target)
PY
