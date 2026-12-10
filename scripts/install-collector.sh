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
    fail "Run this installer using sudo."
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
    fail "The collector must not run as root."

WEB_GROUP="$(id -gn "$WEB_USER")"

# Restrict values used in the systemd unit.
for value in "$NC" "$PHP" "$WEB_USER" "$WEB_GROUP"; do
    [[ "$value" =~ ^[a-zA-Z0-9_./-]+$ ]] ||
        fail "Unsupported characters in service configuration."
done

if [[ -e "$UNIT" || -L "$UNIT" ]] ||
   systemctl cat "$SERVICE" >/dev/null 2>&1; then
    fail "Collector service already exists. Existing configuration preserved."
fi

echo "Checking PHP PCNTL support..."

runuser -u "$WEB_USER" -- "$PHP" -r \
    'exit(extension_loaded("pcntl") ? 0 : 1);' ||
    fail "PHP PCNTL extension is required."

echo "Checking Nextcloud collector command..."

runuser -u "$WEB_USER" -- "$PHP" "$NC/occ" \
    help victronsolarmonitor:stream >/dev/null ||
    fail "Collector command unavailable. Enable the application first."

echo "Installing collector service..."

cat > "$UNIT" <<UNITFILE
[Unit]
Description=Nextcloud Victron Solar Monitor MQTT Collector
After=network-online.target
Wants=network-online.target
StartLimitIntervalSec=0

[Service]
Type=simple
User=$WEB_USER
Group=$WEB_GROUP
WorkingDirectory=$NC
ExecStart=$PHP $NC/occ victronsolarmonitor:stream
Restart=always
RestartSec=5
TimeoutStopSec=30
KillSignal=SIGTERM
NoNewPrivileges=true

[Install]
WantedBy=multi-user.target
UNITFILE

chmod 644 "$UNIT"

systemctl daemon-reload
systemctl enable --now "$SERVICE"

echo
echo "Collector service installed and started."
echo "Automatic startup at boot has been enabled."
echo
echo "Open the Victron Solar Monitor administration page."
echo "Once the collector is detected, select Real-time collection."
echo
echo "Check service status with:"
echo "  sudo systemctl status $SERVICE"
