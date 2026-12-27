#!/usr/bin/env bash
# =============================================================================
# build-release.sh  —  Bandhan Community production release builder
#
# Produces:
#   dist/bandhan-community.zip      – Free plugin (minified CSS/JS, readable PHP)
#   dist/bandhan-community-pro.zip  – Pro plugin  (PHP-stripped)
#
# Requirements (must be in PATH):
#   node, npm, zip
#
# Usage:
#   cd /path/to/plugins/bandhan-community
#   bash build-release.sh
# =============================================================================

set -euo pipefail

# ---------------------------------------------------------------------------
# Paths
# ---------------------------------------------------------------------------
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
FREE_DIR="$SCRIPT_DIR"                        # bandhan-community/
PRO_DIR="$(dirname "$FREE_DIR")/bandhan-community-pro"  # bandhan-community-pro/
DIST_DIR="$FREE_DIR/dist"

# All staging is done in /tmp (sandbox-native fs) to avoid cross-mount
# permission issues. Only the final ZIPs are moved into dist/.
STAGING_ROOT="/tmp/bc-release-$$"
FREE_STAGING="$STAGING_ROOT/free/bandhan-community"
PRO_STAGING="$STAGING_ROOT/pro/bandhan-community-pro"

FREE_ZIP="$DIST_DIR/bandhan-community.zip"
PRO_ZIP="$DIST_DIR/bandhan-community-pro.zip"

# ---------------------------------------------------------------------------
# Helpers
# ---------------------------------------------------------------------------
echo_step() { echo; echo "──────────────────────────────────────"; echo "  $*"; echo "──────────────────────────────────────"; }
echo_ok()   { echo "  ✓ $*"; }
echo_warn() { echo "  ⚠ $*"; }

# ---------------------------------------------------------------------------
# Preflight checks
# ---------------------------------------------------------------------------
echo_step "Preflight checks"

for cmd in node npm zip; do
  if ! command -v "$cmd" &>/dev/null; then
    echo "ERROR: '$cmd' is required but not found in PATH." >&2
    exit 1
  fi
done

if [ ! -d "$PRO_DIR" ]; then
  echo "ERROR: Pro plugin not found at: $PRO_DIR" >&2
  exit 1
fi

# ---------------------------------------------------------------------------
# Runtime artefacts that are NOT in git but ARE required at runtime.
#
# /vendor and /node_modules are gitignored, and the Vite bundles under
# public/assets/js/ are build output. A clone that has not run `composer
# install` and `npm run build` will still zip perfectly happily — and produce a
# package that white-screens on activation (no autoloader) or renders an
# unstyled, non-interactive page (no Alpine bundle).
#
# Both failures appear only on the machine the zip is installed on, never on the
# machine it was built on, which makes them expensive to diagnose. Failing here
# costs one line of output instead.
# ---------------------------------------------------------------------------
REQUIRED_ARTEFACTS=(
  "$FREE_DIR/vendor/autoload.php"
  "$FREE_DIR/public/assets/js/bandhan-community.js"
  "$FREE_DIR/public/assets/js/polyfills-legacy.js"
  "$FREE_DIR/public/assets/css/bandhan-community.css"
  "$FREE_DIR/public/assets/css/dashboard.css"
  "$FREE_DIR/public/assets/icons/sprite.svg"
)

MISSING=0
for artefact in "${REQUIRED_ARTEFACTS[@]}"; do
  if [ ! -s "$artefact" ]; then
    echo "ERROR: required build artefact missing or empty: ${artefact#"$FREE_DIR"/}" >&2
    MISSING=$(( MISSING + 1 ))
  fi
done

if [ "$MISSING" -gt 0 ]; then
  echo >&2
  echo "  Run these in $FREE_DIR before building:" >&2
  echo "    composer install --no-dev --optimize-autoloader" >&2
  echo "    npm ci && npm run build" >&2
  exit 1
fi

echo_ok "node $(node --version), npm $(npm --version)"
echo_ok "Runtime artefacts present (vendor autoloader, JS bundles, CSS, sprite)"
echo_ok "Free plugin: $FREE_DIR"
echo_ok "Pro  plugin: $PRO_DIR"

# ---------------------------------------------------------------------------
# 1. Clean dist and recreate staging directories
# ---------------------------------------------------------------------------
echo_step "1. Prepare dist/ and staging directories"

rm -rf "$STAGING_ROOT"
mkdir -p "$FREE_STAGING" "$PRO_STAGING" "$DIST_DIR"

echo_ok "Staging directories created"

# ---------------------------------------------------------------------------
# 2. Stage the FREE plugin  (rsync-style copy with exclusions)
# ---------------------------------------------------------------------------
echo_step "2. Copy free plugin → staging"

# Files/dirs to exclude from the free plugin ZIP.
# Leading "/" anchors the pattern to the rsync source root (top-level only).
# Patterns without "/" match at any depth (e.g. .DS_Store, *.log).
RSYNC_EXCLUDES=(
  "--exclude=.DS_Store"
  "--exclude=.git"
  "--exclude=/node_modules"
  "--exclude=/src"
  "--exclude=/tests"
  "--exclude=/docs"
  "--exclude=/tools"
  "--exclude=/assets"        # old/duplicate top-level CSS folder
  "--exclude=/views"         # old views superseded by public/views/
  "--exclude=/_old-buddy-logos-to-delete"
  "--exclude=vendor/bin"
  "--exclude=/scripts"       # build tooling — not needed at runtime
  "--exclude=/dist"
  "--exclude=*.log"
  "--exclude=*.map"
  "--exclude=/phpunit.xml"
  "--exclude=/playwright.config.ts"
  "--exclude=/vite.config.js"
  "--exclude=/package.json"
  "--exclude=/package-lock.json"
  "--exclude=/composer.lock"
  "--exclude=/README.md"
  "--exclude=/AUDIT-REPORT.md"
  "--exclude=/FEATURE-AUDIT.md"
  "--exclude=/.gitignore"
  "--exclude=/.distignore"
  "--exclude=/blocks/package.json"
  "--exclude=/.wordpress-org"
  "--exclude=/.github"
  "--exclude=/SECURITY.md"
  "--exclude=/RELEASING.md"
  "--exclude=/build-release.sh"
  "--exclude=.eslintrc*"
  "--exclude=.stylelintrc*"
  "--exclude=.phpcs.xml*"
  "--exclude=phpcs.xml*"
  "--exclude=phpstan.neon*"
)

# The migration test harness is a secret-gated endpoint that can seed and tear
# down demo data, activate plugins, and run or roll back an import — with its
# key in the file in plain text. Excluded by default, because "remember to
# delete it before release" is not a safeguard; the one time it is forgotten is
# the time it matters.
#
# Set BNDC_TEST_BUILD=1 to include it when building a zip for a test site.
if [ "${BNDC_TEST_BUILD:-0}" = "1" ]; then
  if [ -f "$FREE_DIR/bc-temp-migration-lab.php" ]; then
    echo "  ⚠ TEST BUILD — including bc-temp-migration-lab.php. Do NOT publish this zip." >&2
  else
    echo "  ⚠ BNDC_TEST_BUILD=1 but bc-temp-migration-lab.php is not present." >&2
  fi
else
  RSYNC_EXCLUDES+=( "--exclude=/bc-temp-migration-lab.php" )
fi

rsync -a --quiet "${RSYNC_EXCLUDES[@]}" "$FREE_DIR/" "$FREE_STAGING/"

echo_ok "Free plugin staged ($(find "$FREE_STAGING" -type f | wc -l | tr -d ' ') files)"

# ---------------------------------------------------------------------------
# 3. Stage the PRO plugin
# ---------------------------------------------------------------------------
echo_step "3. Copy pro plugin → staging"

PRO_EXCLUDES=(
  ".DS_Store"
  ".git"
  "/.github"
  "/.gitignore"
  "/.wp-env.json"
  "/docs"
  "/build"
  "/_free"
  "/.bc-free"
  "node_modules"
  "*.log"
  "*.map"
  "*.zip"
)

RSYNC_PRO_EXCLUDES=()
for excl in "${PRO_EXCLUDES[@]}"; do
  RSYNC_PRO_EXCLUDES+=("--exclude=$excl")
done

rsync -a --quiet "${RSYNC_PRO_EXCLUDES[@]}" "$PRO_DIR/" "$PRO_STAGING/"

echo_ok "Pro plugin staged ($(find "$PRO_STAGING" -type f | wc -l | tr -d ' ') files)"

# ---------------------------------------------------------------------------
# 4. Minify CSS and standalone JS in the FREE staging copy
# ---------------------------------------------------------------------------
echo_step "4. Minify CSS and standalone JS (free plugin)"

node "$FREE_DIR/scripts/minify-assets.mjs" "$FREE_STAGING"

# ---------------------------------------------------------------------------
# 5. Strip PHP comments/whitespace from FREE plugin staging
# ---------------------------------------------------------------------------
echo_step "5. Strip PHP source (free plugin)"

# The WordPress.org build keeps PHP human-readable: comments (including
# translators: comments and phpcs notes) and formatting stay. Set BNDC_STRIP_PHP=1
# only for a private build.
if [ "${BNDC_STRIP_PHP:-0}" = "1" ]; then

  FREE_PHP_COUNT=0
  while IFS= read -r -d '' phpfile; do
    node "$FREE_DIR/scripts/strip-php.mjs" "$phpfile" "${phpfile}.stripped"
    if [ -s "${phpfile}.stripped" ]; then
      mv "${phpfile}.stripped" "$phpfile"
      (( FREE_PHP_COUNT++ )) || true
    else
      rm -f "${phpfile}.stripped"
      echo_warn "strip-php produced empty output for: $phpfile — kept original"
    fi
  done < <(find "$FREE_STAGING" -name "*.php" -print0)

  echo_ok "Stripped $FREE_PHP_COUNT PHP files"
else
  echo_ok "Free plugin PHP left readable (set BNDC_STRIP_PHP=1 to strip)"
fi

# ---------------------------------------------------------------------------
# 6. Strip PHP comments/whitespace from PRO plugin staging
# ---------------------------------------------------------------------------
echo_step "6. Strip PHP source (pro plugin)"

PRO_PHP_COUNT=0
while IFS= read -r -d '' phpfile; do
  node "$FREE_DIR/scripts/strip-php.mjs" "$phpfile" "${phpfile}.stripped"
  if [ -s "${phpfile}.stripped" ]; then
    mv "${phpfile}.stripped" "$phpfile"
    (( PRO_PHP_COUNT++ )) || true
  else
    rm -f "${phpfile}.stripped"
    echo_warn "strip-php produced empty output for: $phpfile — kept original"
  fi
done < <(find "$PRO_STAGING" -name "*.php" -print0)

echo_ok "Stripped $PRO_PHP_COUNT PHP files"

# ---------------------------------------------------------------------------
# 7. PHP syntax validation (paranoia check — only if php is available)
# ---------------------------------------------------------------------------
echo_step "7. PHP syntax check (if php is in PATH)"

if command -v php &>/dev/null; then
  PHP_ERRORS=0
  while IFS= read -r -d '' phpfile; do
    if ! php -l "$phpfile" &>/dev/null; then
      echo "  SYNTAX ERROR: $phpfile"
      PHP_ERRORS=$(( PHP_ERRORS + 1 ))
    fi
  done < <(find "$STAGING_ROOT" -name "*.php" -print0)

  if [ "$PHP_ERRORS" -gt 0 ]; then
    echo "ERROR: $PHP_ERRORS PHP file(s) failed syntax check. Aborting." >&2
    exit 1
  fi
  echo_ok "All PHP files passed syntax check"
else
  echo_warn "php not in PATH — skipping syntax check (run 'php -l' manually to verify)"
fi

# ---------------------------------------------------------------------------
# 8. Package ZIP files
# ---------------------------------------------------------------------------
echo_step "8. Create ZIP packages"

# Some network/FUSE filesystems do not allow zip to write directly to the
# destination path (O_CREAT + rename race). We zip into /tmp and then move.
TMP_FREE_ZIP="$STAGING_ROOT/bandhan-community.zip"
TMP_PRO_ZIP="$STAGING_ROOT/bandhan-community-pro.zip"

# Note: we do NOT rm the existing ZIPs first — the mnt filesystem does not
# allow unlink. Instead we zip into /tmp (sandbox-native) then cp -f to
# overwrite in-place (which the mnt filesystem DOES allow).

# Free plugin ZIP (staged in /tmp — no cross-mount issues)
(cd "$STAGING_ROOT/free" && zip -qr "$TMP_FREE_ZIP" bandhan-community/)
cp -f "$TMP_FREE_ZIP" "$FREE_ZIP"
FREE_SIZE=$(du -sh "$FREE_ZIP" | awk '{print $1}')
echo_ok "bandhan-community.zip  →  $FREE_SIZE"

# Pro plugin ZIP
(cd "$STAGING_ROOT/pro" && zip -qr "$TMP_PRO_ZIP" bandhan-community-pro/)
cp -f "$TMP_PRO_ZIP" "$PRO_ZIP"
PRO_SIZE=$(du -sh "$PRO_ZIP" | awk '{print $1}')
echo_ok "bandhan-community-pro.zip  →  $PRO_SIZE"

# ---------------------------------------------------------------------------
# 9. Cleanup staging
# ---------------------------------------------------------------------------
echo_step "9. Clean up staging"
rm -rf "$STAGING_ROOT"
echo_ok "Staging directories removed (/tmp)"

# ---------------------------------------------------------------------------
# Summary
# ---------------------------------------------------------------------------
echo
echo "═══════════════════════════════════════════════"
echo "  Release packages ready in:  dist/"
echo
echo "  bandhan-community.zip     →  $FREE_SIZE"
echo "  bandhan-community-pro.zip →  $PRO_SIZE"
echo "═══════════════════════════════════════════════"
echo
