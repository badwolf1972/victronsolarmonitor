#!/usr/bin/env bash

# Victron Solar Monitor
# Author: Martin Cooper
# SPDX-License-Identifier: AGPL-3.0-or-later

set -euo pipefail

SERVICE="victronsolarmonitor.service"
UNIT="/etc/systemd/system/$SERVICE"

fail() {
    echo "ERROR: $*" >&2
    exit 1
}

if [[ $EUID -ne 0 ]]; then
    fail "Run this script using sudo."
fi

if [[ $# -ne 3 ]]; then
    echo "Usage:"
    echo "  sudo bash $0 NEXTCLOUD_PATH PHP_EXECUTABLE WEB_USER"
    echo
    echo "Example:"
    echo "  sudo bash $0 /var/www/nextcloud /usr/bin/php8.4 www-data"
    exit 1
fi

NC="$(realpath -e -- "$1")"
PHP="$(realpath -e -- "$2")"
WEB_USER="$3"

command -v systemctl >/dev/null ||
    fail "Systemd is not available."

[[ -d /run/systemd/system ]] ||
    fail "Systemd is not running."

[[ -f "$NC/occ" ]] ||
    fail "Nextcloud OCC was not found."

[[ -x "$PHP" ]] ||
    fail "PHP executable was not found."

id "$WEB_USER" >/dev/null 2>&1 ||
    fail "Web server account does not exist."

[[ "$(id -u "$WEB_USER")" -ne 0 ]] ||
    fail "The web server account must not be root."

if [[ ! -e "$UNIT" && ! -L "$UNIT" ]]; then
    echo "Collector service is not installed at $UNIT."
    exit 0
fi

[[ -f "$UNIT" && ! -L "$UNIT" ]] ||
    fail "Unexpected service file type."

grep -Fxq "User=$WEB_USER" "$UNIT" ||
    fail "Service account does not match."

grep -Fxq "WorkingDirectory=$NC" "$UNIT" ||
    fail "Nextcloud installation directory does not match."

grep -Fxq "ExecStart=$PHP $NC/occ victronsolarmonitor:stream" "$UNIT" ||
    fail "Collector command does not match."

MODE="$(runuser -u "$WEB_USER" -- "$PHP" "$NC/occ" \
    config:app:get victronsolarmonitor collection_mode \
    --default-value=standard)" ||
    fail "Unable to determine the saved collection mode."

if [[ "$MODE" != "standard" ]]; then
    fail "Select and save Standard collection in Nextcloud before removing the service."
fi

echo "Stopping and disabling collector service..."

systemctl disable --now "$SERVICE"

echo "Removing collector service..."

rm -- "$UNIT"

systemctl daemon-reload

echo
echo "Collector service removed successfully."
echo "Standard collection remains enabled."
echo "MQTT settings and monitored devices have been preserved."
