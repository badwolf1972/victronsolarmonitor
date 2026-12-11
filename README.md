# Victron Solar Monitor

![Victron Solar Monitor](img/promo.png)

An independent, read-only solar energy and battery monitoring
application for Nextcloud.

Victron Solar Monitor connects to configurable MQTT brokers
and displays live measurements from solar charge controllers,
battery monitors, grid meters and other compatible energy
monitoring devices.

Home Assistant is not required.

## Development status

This branch contains the 0.4.0-alpha.1 development version.

The new multi-field JSON functionality has passed automated
regression tests but is awaiting live MQTT integration and
browser interface testing.

## Features

- Configurable MQTT broker connection
- MQTT authentication and TLS support
- Automatic MQTT device discovery
- Multiple monitored devices and battery banks
- Custom MQTT topic and payload mappings
- Multi-field JSON MQTT payload support
- Automatic JSON field discovery
- Nested JSON objects and arrays
- Configurable JSON extraction paths
- Independent measurements sharing a single MQTT topic
- Generic MQTT measurement profile
- Victron Venus OS measurement mappings
- Raw and converted VE.Direct measurement profiles
- Live solar generation and energy overview
- Battery state of charge and time remaining
- Battery charging and discharging power
- Grid power and voltage monitoring
- Daily and lifetime device statistics
- Solar charge controller status decoding
- Automatic measurement freshness indicators
- Standard background collection
- Optional persistent real-time collection
- Automatic collector availability detection
- Systemd collector installation and removal scripts
- Automatic MQTT reconnection
- Collector heartbeat and health monitoring
- Duplicate and overlapping collection prevention
- Nextcloud light and dark theme support

## Multi-field JSON MQTT support

A single MQTT topic can contain multiple independent measurements.

For example, the topic:

`home/battery/lights_shunt/state`

may publish:

```json
{
    "voltage": 13.05,
    "current": -1.235,
    "power": -16,
    "soc": 59.4,
    "consumed_ah": -12.499,
    "time_remaining": 8.4,
    "time_remaining_minutes": 506
}
```

Automatic discovery identifies the individual fields and
allows each measurement to be configured independently.

| JSON path | Measurement | Unit |
|-----------|-------------|------|
| `/voltage` | Battery voltage | V |
| `/current` | Battery current | A |
| `/power` | Battery power | W |
| `/soc` | State of charge | % |
| `/consumed_ah` | Consumed capacity | Ah |
| `/time_remaining` | Time remaining | h |
| `/time_remaining_minutes` | Time remaining | min |

The generic battery mappings assume values are already
published in the indicated engineering units. Custom
multipliers can be configured where necessary.

Nested objects and arrays are supported using JSON Pointer
paths, for example `/battery/voltage` or `/cells/0/voltage`.

Existing Venus OS `/value` payloads and individual
VE.Direct MQTT topics remain supported.

## Collection modes

### Standard mode

Measurements are collected automatically approximately
every five minutes when Nextcloud uses its recommended
cron schedule.

No additional collector service is required.

### Real-time mode

A persistent MQTT collector runs independently of the web
interface and normally publishes measurement snapshots
approximately every five seconds.

The collector supports automatic MQTT reconnection,
progressive retry delays and heartbeat monitoring.

Real-time collection requires a separately configured
background service.

Installation and removal scripts are included for Linux
servers using systemd.

The administration interface automatically detects a running
collector and enables real-time selection when available.

The saved collection mode is preserved during server reboots
and temporary collector outages.

See the real-time collector documentation for installation
instructions.

## User permissions

Authenticated users with access to the application can view
the shared energy monitoring dashboard.

MQTT configuration, device discovery, measurement configuration
and collection mode management are restricted to administrators.

Unauthenticated visitors cannot access monitoring data.

## Requirements

- Nextcloud 35
- A PHP version supported by Nextcloud 35
- Access to a compatible MQTT broker
- Redis or a compatible renewable shared locking backend
- PHP PCNTL extension for real-time collection
- A suitable service manager for persistent collection

The application has been developed and tested using
Nextcloud 35, PHP 8.4, Redis, Mosquitto and systemd on Ubuntu.

## Documentation

- [Installation](docs/INSTALLATION.md)
- [MQTT configuration](docs/MQTT-CONFIGURATION.md)
- [Real-time collector](docs/REALTIME-COLLECTOR.md)
- [Troubleshooting](docs/TROUBLESHOOTING.md)

## Automated testing

The development test suite contains 115 automated tests.

Run the tests from the application source directory:

```bash
php tests/measurement-converter.php
php tests/json-measurements.php
php tests/json-discovery.php
php tests/configuration-identity.php
node tests/measurement-mapping.js
```

The tests cover measurement conversion, JSON extraction,
automatic discovery, measurement mapping recommendations
and configuration fingerprint compatibility.

## Current limitations

This is an early development release.

Persistent historical measurement storage, historical graphs
and energy reports are not yet implemented.

Daily and lifetime statistics currently displayed are obtained
from the monitored devices themselves.

Support for individual MQTT topic structures depends on the
available measurement mappings and device configuration.

A database-backed collection locking fallback is planned.

## Roadmap

- Persistent historical measurement storage
- Historical graphs
- Daily, monthly and annual energy reports
- Configurable data retention
- Database-backed collection locking
- Additional device and measurement profiles
- Battery capacity and equivalent cycle statistics

## Disclaimer

This is an independent project and is not affiliated with,
endorsed by or supported by Victron Energy.

The application is intended for monitoring purposes only.
It does not control connected energy equipment.

## Licence

GNU Affero General Public License v3.0 or later
(AGPL-3.0-or-later).

## Author

Martin Cooper
