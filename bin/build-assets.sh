#!/usr/bin/env bash
#
# Make the minified copy of every script and stylesheet in assets/
# (consent.js -> consent.min.js), and check that the copies are up to date.
#
#   bash bin/build-assets.sh                # write the copies beside the sources
#   bash bin/build-assets.sh --check        # exit 1 when a copy is missing, is not what its source gives, or has no source
#   bash bin/build-assets.sh --self-check   # prove on a throwaway copy that --check notices each of those
#
# Needs node 18 or later, npx and the npm registry. The tool is esbuild at the
# exact version below. It needs no lock file: its only dependency is its own
# program for this machine, which it names at that same exact version.
#
# Scripts: whitespace, local names and syntax, kept to the ES5 the sources are
# written in (newer syntax in a source is an error, not a silent rewrite).
# Properties and globals keep their names: window.BFConsent, bfconsentConfig.
# Stylesheets: comments and whitespace only, so every rule stays as written.
#
# Each copy starts with the plugin's name and licence, its source and the first
# 12 digits of the source's SHA-256. tests/Unit/AssetsTest.php compares that
# number, so a changed source with an old copy fails there too, without node.
#
# The same file is in BlueFairy Consent and BlueFairy Consent Pro. Developer
# tool, not shipped.
#
set -euo pipefail

ESBUILD=0.25.12
ROOT=$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)
NAME=$(sed -n 's/^ \* Plugin Name: *//p' "$ROOT"/bluefairy-*.php)
LICENCE=$(sed -n 's/^ \* License: *//p' "$ROOT"/bluefairy-*.php)
[[ -n "$NAME" && -n "$LICENCE" ]] || { echo "build-assets: no plugin name or licence in $ROOT/bluefairy-*.php" >&2; exit 1; }

WORK=$(mktemp -d)
trap 'rm -rf "$WORK"' EXIT

# Failures are returned by hand: bash ignores "set -e" in a function called from an "if".

# build <from> <to>: minify every source in <from>/assets into <to>/assets.
build() {
	local from=$1 to=$2 file rel copy sum banner n=0
	for file in "$from"/assets/js/*.js "$from"/assets/css/*.css; do
		[[ -f "$file" && "$file" != *.min.js && "$file" != *.min.css ]] || continue
		rel=${file#"$from"/}
		copy="$to/${rel%.*}.min.${rel##*.}"
		sum=$(sha256sum "$file") || return 1
		banner="/*! $NAME | $LICENCE | $rel ${sum:0:12} */"
		if [[ "$rel" == *.js ]]; then
			npx --yes "esbuild@$ESBUILD" "$file" --log-level=warning --minify --target=es5 "--banner:js=$banner" "--outfile=$copy" < /dev/null || return 1
		else
			npx --yes "esbuild@$ESBUILD" "$file" --log-level=warning --minify-whitespace "--banner:css=$banner" "--outfile=$copy" < /dev/null || return 1
		fi
		[[ -s "$copy" ]] || { echo "build-assets: nothing was written for $rel" >&2; return 1; }
		n=$((n + 1))
	done
	[[ $n -gt 0 ]] || { echo "build-assets: no source found in $from/assets" >&2; return 1; }
	echo "build-assets: $n files minified"
}

# check <root>: build again beside <root> and compare byte for byte.
check() {
	local root=$1 fresh="$WORK/fresh" file rel n=0 bad=0
	rm -rf "$fresh"
	build "$root" "$fresh" > /dev/null || return 1
	for file in "$fresh"/assets/*/*.min.*; do
		rel=${file#"$fresh"/}
		n=$((n + 1))
		if [[ ! -f "$root/$rel" ]]; then
			echo "MISSING    $rel"
			bad=1
		elif ! cmp -s "$file" "$root/$rel"; then
			echo "OUT OF DATE $rel"
			bad=1
		fi
	done
	for file in "$root"/assets/*/*.min.*; do
		rel=${file#"$root"/}
		if [[ -f "$file" && ! -f "$fresh/$rel" ]]; then
			echo "NO SOURCE  $rel"
			bad=1
		fi
	done
	if [[ $bad -ne 0 ]]; then
		echo "build-assets: the minified files do not match their sources. Run: bash bin/build-assets.sh"
		return 1
	fi
	echo "build-assets: $n minified files match their sources"
}

# plant <what> <file in assets/>: spoil the throwaway copy in one way.
plant() {
	local copy="$WORK/plugin/assets/${2%.*}.min.${2##*.}"
	case "$1" in
		'MISSING') rm "$copy" ;;
		'OUT OF DATE') printf '\n/* changed */\n' >> "$WORK/plugin/assets/$2" ;;
		'NO SOURCE') cp "$copy" "$WORK/plugin/assets/${2%.*}-old.min.${2##*.}" ;;
	esac
}

self_check() {
	local file what out bad=0
	mkdir -p "$WORK/good" "$WORK/plugin"
	cp -R "$ROOT/assets" "$WORK/good/"
	find "$WORK/good" -name '*.min.*' -delete
	build "$WORK/good" "$WORK/good" || return 1
	check "$WORK/good" || { echo "self-check: FAILED, a fresh build does not pass"; return 1; }
	for file in "$WORK"/good/assets/js/*.js "$WORK"/good/assets/css/*.css; do
		[[ "$file" != *.min.* ]] || continue
		file=${file#"$WORK"/good/assets/}
		for what in 'MISSING' 'OUT OF DATE' 'NO SOURCE'; do
			rm -rf "$WORK/plugin/assets"
			cp -R "$WORK/good/assets" "$WORK/plugin/"
			plant "$what" "$file"
			if out=$(check "$WORK/plugin") || [[ "$out" != *"$what"* ]]; then
				echo "self-check: FAILED, not noticed: $what, $file"
				bad=1
			else
				echo "self-check: noticed: $what, $file"
			fi
		done
	done
	return $bad
}

case "${1:-}" in
	'') build "$ROOT" "$ROOT" ;;
	--check) check "$ROOT" ;;
	--self-check) self_check ;;
	*) echo "usage: bash bin/build-assets.sh [--check|--self-check]" >&2; exit 2 ;;
esac
