#!/bin/bash
# Build the widget APK with the Android command line tools, no Gradle.
# Debian or Ubuntu: apt install aapt apksigner zipalign dalvik-exchange openjdk-21-jdk-headless
# Usage: ANDROID_JAR=... KEYSTORE=... KEYSTORE_PASS_FILE=... bash android/build.sh [output.apk]
#   ANDROID_JAR  framework of API 34: android.jar of the SDK, or org.robolectric:android-all:14-robolectric-10818077 from Maven Central
#   KEYSTORE     signing key (alias "widget"). Keep it: Android only accepts an update signed with the same key.
#   APP_URL      your server, https only (default: the author's)
set -euo pipefail
cd "$(dirname "$0")"
out=$(realpath -m "${1:-widget.apk}")
: "${ANDROID_JAR:?}" "${KEYSTORE:?}" "${KEYSTORE_PASS_FILE:?}"
url=${APP_URL:-https://pudpuff.kaifi.ca}
[[ "$url" =~ ^https?://[A-Za-z0-9.:-]+$ ]] || { echo "APP_URL: origin only, no path" >&2; exit 1; }
t=$(mktemp -d); trap 'rm -rf "$t"' EXIT
mkdir -p "$t/gen/ca/kaifi/pudpuff/widget" "$t/classes"
printf 'package ca.kaifi.pudpuff.widget;\nfinal class Config { static final String URL = "%s"; }\n' "$url" > "$t/gen/ca/kaifi/pudpuff/widget/Config.java"
aapt2 compile --dir res -o "$t/res.zip"
aapt2 link -I "$ANDROID_JAR" --manifest AndroidManifest.xml --java "$t/gen" -o "$t/base.apk" "$t/res.zip"
find src "$t/gen" -name '*.java' > "$t/sources"
javac -encoding UTF-8 --release 8 -Xlint:-options -cp "$ANDROID_JAR" -d "$t/classes" "@$t/sources"
[ -z "${CLASSES_OUT:-}" ] || cp -r "$t/classes/." "$CLASSES_OUT"
dalvik-exchange --dex --min-sdk-version=26 --output="$t/classes.dex" "$t/classes"
(cd "$t" && zip -q -j base.apk classes.dex)
zipalign -f 4 "$t/base.apk" "$t/aligned.apk"
apksigner sign --ks "$KEYSTORE" --ks-key-alias widget --ks-pass "file:$KEYSTORE_PASS_FILE" --min-sdk-version 26 --out "$out" "$t/aligned.apk"
rm -f "$out.idsig"
apksigner verify --min-sdk-version 26 "$out"
echo "$out"
