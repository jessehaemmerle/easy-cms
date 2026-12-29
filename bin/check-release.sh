#!/bin/sh
# Prüft für GitHub Actions, ob dieser Stand veröffentlicht werden darf, und gibt den Tag aus, etwa v1.1.0.
set -eu
cd "$(dirname "$0")/.."
version=$(sed -n "s/^const EASYCMS_VERSION = '\(.*\)';\r\{0,1\}$/\1/p" app/bootstrap.php)
[ -n "$version" ] || { echo "Version nicht gefunden" >&2; exit 1; }
tag="v$version"
case "$GITHUB_REF" in
  refs/heads/main|"refs/tags/$tag") ;;
  refs/tags/*) echo "Der Tag heißt ${GITHUB_REF#refs/tags/}, in app/bootstrap.php steht aber $version." >&2; exit 1 ;;
  *) echo "Releases entstehen nur aus main." >&2; exit 1 ;;
esac
at=$(git rev-parse -q --verify "refs/tags/$tag^{commit}" || true)
if [ -n "$at" ] && [ "$at" != "$(git rev-parse HEAD)" ]; then
  echo "$tag gibt es schon. Erhöhe zuerst die Version in app/bootstrap.php." >&2; exit 1
fi
echo "$tag"
