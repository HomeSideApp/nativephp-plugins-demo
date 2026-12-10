#!/usr/bin/env bash
#
# Publish one APK update channel.
#
#   bin/publish-channel.sh <channel> <path-to-apk> <version_code> <version> [notes]
#
#   bin/publish-channel.sh dev    ../build/app-dev.apk   12 0.2.0 "Fixes the retry loop"
#   bin/publish-channel.sh stable ../build/app-release.apk 10 0.1.0
#
# A channel is a GitHub release carrying two assets:
#
#   latest.json   what the app fetches (version, version_code, apk_url, sha256)
#   app-<version>.apk   the build itself
#
# `dev` uses a moving `dev-latest` tag that is recreated on every publish, so its
# manifest URL never changes. `stable` uses a versioned tag and relies on
# GitHub's `releases/latest`, which means a stable publish must not be a
# pre-release. Requires the `gh` CLI, authenticated.
set -euo pipefail

CHANNEL="${1:-}"
APK="${2:-}"
VERSION_CODE="${3:-}"
VERSION="${4:-}"
NOTES="${5:-}"

usage() {
    sed -n '3,16p' "$0" | sed 's/^# \{0,1\}//'
    exit 1
}

[ -n "$CHANNEL" ] && [ -n "$APK" ] && [ -n "$VERSION_CODE" ] && [ -n "$VERSION" ] || usage
case "$CHANNEL" in
    dev|stable) ;;
    *) echo "error: channel must be 'dev' or 'stable', got '$CHANNEL'" >&2; exit 1 ;;
esac
[ -f "$APK" ] || { echo "error: APK not found: $APK" >&2; exit 1; }
[[ "$VERSION_CODE" =~ ^[0-9]+$ ]] || { echo "error: version_code must be a positive integer" >&2; exit 1; }

# The version is SemVer 2.0.0 (MAJOR.MINOR.PATCH with optional -prerelease and
# +build). A leading "v" is accepted and stripped: it belongs to the tag name,
# not to the version, and keeping it would build a "vv1.0.0" tag.
SEMVER='^(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)(-(0|[1-9][0-9]*|[0-9]*[a-zA-Z-][0-9a-zA-Z-]*)(\.(0|[1-9][0-9]*|[0-9]*[a-zA-Z-][0-9a-zA-Z-]*))*)?(\+[0-9a-zA-Z-]+(\.[0-9a-zA-Z-]+)*)?$'
RAW_VERSION="$VERSION"
VERSION="${VERSION#v}"
[[ "$VERSION" =~ $SEMVER ]] || {
    echo "error: version must be SemVer MAJOR.MINOR.PATCH, got '$RAW_VERSION'" >&2
    exit 1
}
command -v gh >/dev/null || { echo "error: the gh CLI is required" >&2; exit 1; }
command -v jq >/dev/null || { echo "error: jq is required" >&2; exit 1; }

if [ "$CHANNEL" = "dev" ]; then
    TAG="dev-latest"
    PRERELEASE="--prerelease"
    TITLE="Development build $VERSION"
else
    TAG="v$VERSION"
    PRERELEASE=""
    TITLE="$VERSION"
fi

WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT

# Refuse to publish a downgrade on the same channel: a device that already moved
# forward would never be offered this build, and the manifest would lie.
if PREVIOUS="$(gh release view "$TAG" --json assets --jq '.assets[] | select(.name=="latest.json") | .url' 2>/dev/null)" && [ -n "$PREVIOUS" ]; then
    gh release download "$TAG" --pattern latest.json --dir "$WORK" --clobber >/dev/null 2>&1 || true
    if [ -f "$WORK/latest.json" ]; then
        PREVIOUS_CODE="$(jq -r '.version_code // 0' "$WORK/latest.json")"
        if [ "$VERSION_CODE" -lt "$PREVIOUS_CODE" ]; then
            echo "error: $CHANNEL is already at version_code $PREVIOUS_CODE; refusing to publish $VERSION_CODE" >&2
            exit 1
        fi
    fi
fi

APK_NAME="app-${VERSION}.apk"
cp "$APK" "$WORK/$APK_NAME"
APK_SHA="$(sha256sum "$WORK/$APK_NAME" | cut -d' ' -f1)"

if [ "$CHANNEL" = "dev" ]; then
    # `releases/latest` ignores pre-releases, so the dev manifest is addressed by
    # its moving tag rather than by "latest".
    APK_URL="https://github.com/HomeSideApp/nativephp-plugins-demo/releases/download/${TAG}/${APK_NAME}"
else
    APK_URL="https://github.com/HomeSideApp/nativephp-plugins-demo/releases/download/${TAG}/${APK_NAME}"
fi

jq -n \
    --arg version "$VERSION" \
    --argjson version_code "$VERSION_CODE" \
    --argjson min_version_code 0 \
    --arg apk_url "$APK_URL" \
    --arg sha256 "$APK_SHA" \
    --arg notes "$NOTES" \
    '{
        version: $version,
        version_code: $version_code,
        min_version_code: $min_version_code,
        apk_url: $apk_url,
        sha256: $sha256,
        notes: (if $notes == "" then null else $notes end)
    }' > "$WORK/latest.json"

if gh release view "$TAG" >/dev/null 2>&1; then
    gh release upload "$TAG" "$WORK/$APK_NAME" "$WORK/latest.json" --clobber
else
    # shellcheck disable=SC2086
    gh release create "$TAG" "$WORK/$APK_NAME" "$WORK/latest.json" \
        --title "$TITLE" --notes "${NOTES:-$CHANNEL build $VERSION}" $PRERELEASE
fi

echo "published $CHANNEL $VERSION (version_code $VERSION_CODE)"
echo "manifest: $( [ "$CHANNEL" = dev ] \
    && echo "https://github.com/HomeSideApp/nativephp-plugins-demo/releases/download/dev-latest/latest.json" \
    || echo "https://github.com/HomeSideApp/nativephp-plugins-demo/releases/latest/download/latest.json" )"
echo "sha256:   $APK_SHA"
