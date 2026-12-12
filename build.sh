#!/usr/bin/env sh
# LIB-DataStorm · build script
# Bundles the modular src/ files into single dist/ files. No dependencies.
set -eu

cd "$(dirname "$0")"
mkdir -p dist

# --- CSS: tokens first (contains the font @import), then the rest.
{
  echo "/*! LIB-DataStorm v1.0.0 | bundled CSS | MIT */"
  cat src/css/tokens.css src/css/base.css src/css/components.css src/css/charts.css src/css/sheet.css src/css/utilities.css
} > dist/datastorm.css

# --- JS: core -> components -> icons -> init, then the sprite + inject.
{
  echo "/*! LIB-DataStorm v1.0.0 | bundled JS | MIT */"
  cat src/js/core.js src/js/components.js src/js/icons.js src/js/charts.js src/js/sheet.js src/js/datastorm.js
  printf '\nDataStorm.icons.sprite = `'
  cat src/icons/datastorm-icons.svg
  printf '`;\nDataStorm.icons.inject();\n'
} > dist/datastorm.js

# --- Standalone sprite (for <use href="dist/datastorm-icons.svg#ds-i-*"> or PHP).
cp src/icons/datastorm-icons.svg dist/datastorm-icons.svg

echo "Built dist/datastorm.css    ($(wc -c < dist/datastorm.css) bytes)"
echo "Built dist/datastorm.js     ($(wc -c < dist/datastorm.js) bytes)"
echo "Copied dist/datastorm-icons.svg ($(wc -c < dist/datastorm-icons.svg) bytes)"
