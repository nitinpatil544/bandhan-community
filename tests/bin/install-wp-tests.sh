#!/usr/bin/env bash
#
# Installs the WordPress test suite and a test database.
#
# Usage:
#   bash tests/bin/install-wp-tests.sh <db-name> <db-user> <db-pass> [db-host] [wp-version]
#
# Example:
#   bash tests/bin/install-wp-tests.sh bandhan_community_tests root "" localhost latest
#
# Based on the WP Plugin Boilerplate install script.

set -euo pipefail

DB_NAME="${1:-bandhan_community_tests}"
DB_USER="${2:-root}"
DB_PASS="${3:-}"
DB_HOST="${4:-localhost}"
WP_VERSION="${5:-latest}"

WP_TESTS_DIR="${WP_TESTS_DIR:-/tmp/wordpress-tests-lib}"
WP_CORE_DIR="${WP_CORE_DIR:-/tmp/wordpress}"

download() {
    if [ "$(which curl)" ]; then
        curl --silent "$1" > "$2"
    elif [ "$(which wget)" ]; then
        wget --quiet -O "$2" "$1"
    else
        echo "Error: need curl or wget to download files." >&2
        exit 1
    fi
}

if [[ "$WP_VERSION" == 'latest' ]]; then
    local_version=$(download https://api.wordpress.org/core/version-check/1.7/ /dev/stdout 2>/dev/null \
        | grep '"version"' | head -1 | sed 's/.*"version":"\([^"]*\)".*/\1/')
    WP_VERSION="${local_version:-6.5}"
fi

WP_TESTS_TAG="tags/${WP_VERSION}"

# ── Install WordPress core ───────────────────────────────────────────────────

if [ ! -d "$WP_CORE_DIR" ]; then
    mkdir -p "$WP_CORE_DIR"
    download "https://wordpress.org/wordpress-${WP_VERSION}.tar.gz" /tmp/wp.tar.gz
    tar --strip-components=1 -zxmf /tmp/wp.tar.gz -C "$WP_CORE_DIR"
    rm /tmp/wp.tar.gz
fi

# ── Install WordPress test library ──────────────────────────────────────────

if [ ! -d "$WP_TESTS_DIR/includes" ]; then
    mkdir -p "$WP_TESTS_DIR"
    download \
        "https://develop.svn.wordpress.org/${WP_TESTS_TAG}/tests/phpunit/includes/bootstrap.php" \
        "$WP_TESTS_DIR/includes/bootstrap.php"
    download \
        "https://develop.svn.wordpress.org/${WP_TESTS_TAG}/tests/phpunit/includes/factory.php" \
        "$WP_TESTS_DIR/includes/factory.php"
    download \
        "https://develop.svn.wordpress.org/${WP_TESTS_TAG}/tests/phpunit/includes/testcase.php" \
        "$WP_TESTS_DIR/includes/testcase.php"
    download \
        "https://develop.svn.wordpress.org/${WP_TESTS_TAG}/tests/phpunit/includes/functions.php" \
        "$WP_TESTS_DIR/includes/functions.php"
fi

# ── Create wp-tests-config.php ──────────────────────────────────────────────

if [ ! -f "$WP_TESTS_DIR/wp-tests-config.php" ]; then
    download \
        "https://develop.svn.wordpress.org/${WP_TESTS_TAG}/wp-tests-config-sample.php" \
        "$WP_TESTS_DIR/wp-tests-config.php"

    # Fill in config values.
    sed -i "s|dirname( __FILE__ ) . '/src/'|'${WP_CORE_DIR}/'|" "$WP_TESTS_DIR/wp-tests-config.php"
    sed -i "s/youremptytestdbnamehere/${DB_NAME}/"    "$WP_TESTS_DIR/wp-tests-config.php"
    sed -i "s/yourusernamehere/${DB_USER}/"           "$WP_TESTS_DIR/wp-tests-config.php"
    sed -i "s/yourpasswordhere/${DB_PASS}/"           "$WP_TESTS_DIR/wp-tests-config.php"
    sed -i "s|localhost|${DB_HOST}|"                  "$WP_TESTS_DIR/wp-tests-config.php"
fi

# ── Create test database ─────────────────────────────────────────────────────

EXTRA=""
if [ -n "$DB_PASS" ]; then
    EXTRA="-p${DB_PASS}"
fi

# Drop and recreate (ensures a clean state).
mysqladmin drop  "$DB_NAME" -f --user="$DB_USER" --password="$DB_PASS" --host="$DB_HOST" 2>/dev/null || true
mysqladmin create "$DB_NAME"  --user="$DB_USER" --password="$DB_PASS" --host="$DB_HOST"

echo ""
echo "✅ WordPress test suite installed."
echo "   Core:    ${WP_CORE_DIR}"
echo "   Suite:   ${WP_TESTS_DIR}"
echo "   DB:      ${DB_NAME}@${DB_HOST}"
echo ""
echo "Run tests with:"
echo "   ./vendor/bin/phpunit"
