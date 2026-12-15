#!/usr/bin/env python3
"""Build the Joomla install ZIP of plg_system_fgadminer.

Usage:  python3 tools/build-release.py [output-dir]

Reads the version from fgadminer.xml, packs exactly the files Joomla needs
(no tests, tools, CI, assets or dev-config files) into
plg_system_fgadminer_vX.Y.Z.zip and prints "<path> <sha256>".

The archive is reproducible for the same input and zlib build: files are added
in sorted order with a fixed timestamp and fixed permissions.
"""
import hashlib
import os
import re
import sys
import zipfile

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))

TOP_FILES = [
    'CHANGELOG.md', 'LICENSE', 'README.md',
    'fgadminer.php', 'fgadminer.xml', 'script.php',
]
TREES = ['language', 'media']
SKIP_NAMES = {'.DS_Store', 'Thumbs.db'}
FIXED_TIME = (2020, 1, 1, 0, 0, 0)


def manifest_version():
    with open(os.path.join(ROOT, 'fgadminer.xml'), encoding='utf-8') as fh:
        match = re.search(r'<version>\s*([^<\s]+)\s*</version>', fh.read())
    if not match:
        sys.exit('No <version> found in fgadminer.xml')
    return match.group(1)


def collect():
    files = list(TOP_FILES)
    for tree in TREES:
        for dirpath, dirnames, filenames in os.walk(os.path.join(ROOT, tree)):
            dirnames.sort()
            for name in filenames:
                if name in SKIP_NAMES or name.endswith('.zip'):
                    continue
                full = os.path.join(dirpath, name)
                files.append(os.path.relpath(full, ROOT).replace(os.sep, '/'))
    missing = [f for f in files if not os.path.isfile(os.path.join(ROOT, f))]
    if missing:
        sys.exit('Missing files: ' + ', '.join(missing))
    return sorted(files)


def main():
    out_dir = sys.argv[1] if len(sys.argv) > 1 else os.path.join(ROOT, 'dist')
    os.makedirs(out_dir, exist_ok=True)
    version = manifest_version()
    target = os.path.join(out_dir, 'plg_system_fgadminer_v%s.zip' % version)

    with zipfile.ZipFile(target, 'w', zipfile.ZIP_DEFLATED, compresslevel=9) as zf:
        for rel in collect():
            info = zipfile.ZipInfo(rel, FIXED_TIME)
            info.compress_type = zipfile.ZIP_DEFLATED
            info.external_attr = 0o644 << 16
            with open(os.path.join(ROOT, rel), 'rb') as fh:
                zf.writestr(info, fh.read(), zipfile.ZIP_DEFLATED, 9)

    with open(target, 'rb') as fh:
        digest = hashlib.sha256(fh.read()).hexdigest()
    print('%s %s' % (target, digest))


if __name__ == '__main__':
    main()
