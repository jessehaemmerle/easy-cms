#!/bin/sh
# Baut dist/easy-cms-<Version>.zip aus dem letzten Commit: nur, was auf den Webspace gehört.
set -eu
cd "$(dirname "$0")/.."
version=$(sed -n "s/^const EASYCMS_VERSION = '\(.*\)';\r\{0,1\}$/\1/p" app/bootstrap.php)
[ -n "$version" ] || { echo "Version nicht gefunden" >&2; exit 1; }
mkdir -p dist
out="dist/easy-cms-$version.zip"
rm -f "$out"
git archive --format=zip --prefix=easy-cms/ -o "$out" HEAD .htaccess .user.ini index.php app assets data uploads README.md LICENSE
echo "$out"
