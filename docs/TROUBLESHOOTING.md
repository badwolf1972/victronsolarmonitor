# Troubleshooting

## MQTT connection test fails

Check:

- Broker hostname or IP address
- Broker port
- Username and password
- Network connectivity
- Firewall rules
- TLS configuration
- Server certificate validity

Verify that the broker is accessible from the Nextcloud
server, not just from your desktop computer.

## No devices discovered

Check that devices are actively publishing MQTT messages.

Verify the discovery topic filters.

Discovery listens passively and may not detect devices
that publish infrequently.

## Incorrect measurement values

Check the selected measurement profile.

Verify the measurement unit, payload format and scaling
multiplier.

Raw and converted VE.Direct measurements may require
different scaling factors.

## Dashboard measurements are stale

Check the selected collection mode.

For standard collection, verify that Nextcloud background
jobs are running correctly.

For real-time collection, check the persistent collector
service and MQTT connection status.

## Collector is reconnecting

The collector cannot currently establish or maintain its
MQTT connection.

Check the broker and network connectivity.

The collector automatically retries connections using
progressively increasing retry delays.

## Collector heartbeat is stale

Check whether the persistent collector service is running:

    sudo systemctl status victronsolarmonitor.service

Inspect the service logs:

    sudo journalctl -u victronsolarmonitor.service -n 50

## Shared locking is unavailable

Verify that Nextcloud has a compatible renewable shared
locking backend configured.

Redis is recommended.

The application deliberately prevents collection when
safe shared locking is unavailable.

## Manual collection

Manual collection is available in standard mode.

From the Nextcloud installation directory:

    sudo -u www-data php occ victronsolarmonitor:collect --duration=10

Manual collection is prevented when another collection
operation already holds the shared collection lock.

## Command-line collector status

    sudo -u www-data php occ victronsolarmonitor:status

Adjust the PHP executable and web server account to match
your installation.

## Reporting issues

When reporting an issue, include:

- Victron Solar Monitor version
- Nextcloud version
- PHP version
- Operating system
- MQTT broker software
- Selected collection mode
- Relevant error messages

Remove passwords, authentication tokens, private keys
and other sensitive information before sharing logs.

## Author

Martin Cooper
