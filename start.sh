#!/usr/bin/env bash
set -euo pipefail

echo ""
echo " ======================================================"
echo "  HR Portal — Leave Management System"
echo "  Starting on http://localhost:2408"
echo " ======================================================"
echo ""

# ─────────────────────────────────────────────
# Detect OS / package manager
# ─────────────────────────────────────────────
detect_pkg_manager() {
    if   command -v apt-get &>/dev/null; then echo "apt"
    elif command -v dnf     &>/dev/null; then echo "dnf"
    elif command -v yum     &>/dev/null; then echo "yum"
    elif command -v apk     &>/dev/null; then echo "apk"
    elif command -v brew    &>/dev/null; then echo "brew"
    elif command -v pacman  &>/dev/null; then echo "pacman"
    else echo "unknown"
    fi
}

# ─────────────────────────────────────────────
# Install PHP + SQLite (all-in-one per distro)
# ─────────────────────────────────────────────
install_php() {
    local PM
    PM=$(detect_pkg_manager)
    echo " [INFO] Package manager detected: ${PM}"
    echo " [INFO] Installing PHP and SQLite extension..."
    echo ""
    case "$PM" in
        apt)
            sudo apt-get update -qq
            sudo apt-get install -y php-cli php-sqlite3 php-pdo
            ;;
        dnf)
            sudo dnf install -y php-cli php-pdo php-common
            # pdo_sqlite is included in php-pdo on Fedora/RHEL
            ;;
        yum)
            sudo yum install -y php-cli php-pdo php-common
            ;;
        apk)
            # Alpine Linux
            sudo apk add --no-cache php php-cli php-pdo_sqlite php-pdo
            ;;
        brew)
            brew install php
            # Homebrew PHP includes SQLite by default
            ;;
        pacman)
            # Arch Linux
            sudo pacman -Sy --noconfirm php php-sqlite
            ;;
        *)
            echo " [ERROR] Could not detect a supported package manager."
            echo "         Supported: apt, dnf, yum, apk, brew, pacman"
            echo ""
            echo "         Please install PHP 7.4+ and php-sqlite3 manually, then re-run."
            exit 1
            ;;
    esac
    echo ""
    echo " PHP installation complete."
    echo ""
}

# ─────────────────────────────────────────────
# Install SQLite extension only (if PHP exists
# but extension is missing)
# ─────────────────────────────────────────────
install_sqlite_ext() {
    local PM
    PM=$(detect_pkg_manager)
    echo " [INFO] Installing SQLite PHP extension..."
    case "$PM" in
        apt)    sudo apt-get install -y php-sqlite3 ;;
        dnf)    sudo dnf install -y php-pdo ;;
        yum)    sudo yum install -y php-pdo ;;
        apk)    sudo apk add --no-cache php-pdo_sqlite ;;
        brew)   brew reinstall php ;;
        pacman) sudo pacman -Sy --noconfirm php-sqlite ;;
        *)
            echo " [ERROR] Cannot install SQLite extension automatically."
            echo "         Please install php-sqlite3 or equivalent manually."
            exit 1
            ;;
    esac
    echo ""
}

# ─────────────────────────────────────────────
# Check / Install PHP
# ─────────────────────────────────────────────
if ! command -v php &>/dev/null; then
    echo " [INFO] PHP not found. Installing..."
    install_php
fi

# Verify PHP version (7.4+)
PHP_MAJOR=$(php -r "echo PHP_MAJOR_VERSION;")
PHP_MINOR=$(php -r "echo PHP_MINOR_VERSION;")
PHP_VER="${PHP_MAJOR}.${PHP_MINOR}"

if [ "$PHP_MAJOR" -lt 7 ] || { [ "$PHP_MAJOR" -eq 7 ] && [ "$PHP_MINOR" -lt 4 ]; }; then
    echo " [WARN] PHP ${PHP_VER} found but 7.4+ required. Installing newer version..."
    install_php
    PHP_MAJOR=$(php -r "echo PHP_MAJOR_VERSION;")
    PHP_MINOR=$(php -r "echo PHP_MINOR_VERSION;")
    PHP_VER="${PHP_MAJOR}.${PHP_MINOR}"
fi

# ─────────────────────────────────────────────
# Check / Install PDO SQLite
# ─────────────────────────────────────────────
if ! php -r "new PDO('sqlite::memory:');" &>/dev/null; then
    echo " [INFO] PDO SQLite extension not found. Installing..."
    install_sqlite_ext

    # Verify after install
    if ! php -r "new PDO('sqlite::memory:');" &>/dev/null; then
        echo " [ERROR] PDO SQLite still not available after install."
        echo "         Try: sudo apt-get install php-sqlite3  (or equivalent)"
        exit 1
    fi
fi

# ─────────────────────────────────────────────
# Ensure data directory exists and is writable
# ─────────────────────────────────────────────
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
cd "$SCRIPT_DIR"

mkdir -p data
chmod 755 data

# ─────────────────────────────────────────────
# Start server
# ─────────────────────────────────────────────
echo " ──────────────────────────────────────────"
echo "  PHP ${PHP_VER} — Server starting..."
echo " ──────────────────────────────────────────"
echo ""
echo "  URL      : http://localhost:2408"
echo "  First run: You will be prompted to create an admin password."
echo ""
echo "  Press Ctrl+C to stop the server."
echo " ──────────────────────────────────────────"
echo ""

php -S 0.0.0.0:2408 -t public
