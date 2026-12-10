# Changelog

## 0.3.0

### Added

- Standard and real-time collection administration.
- Live collector health and connection monitoring.
- Collector heartbeat and command-line status reporting.
- Renewable shared collection locking.
- Duplicate collector prevention.
- Grid power in the energy overview.
- Battery charging and discharging power in the overview.
- Generic grid meter measurement mappings.
- Installation and configuration documentation.
- Real-time collector installation guide.
- Troubleshooting documentation.
- Automatic systemd collector installation script.
- Safe collector removal script.
- Automatic real-time collector availability detection.
- Server-side validation of collector availability.

### Improved

- Dashboard access for authenticated non-administrator users.
- Administrator-only protection for configuration and management APIs.

- Automatic recovery following collector process failure.
- Coordination between collection modes.
- MQTT connection failure handling.
- Collector status reporting during interruptions.
- Lifetime energy display formatting.
- Battery time since full charge formatting.
- Clearer collection mode descriptions.
- Disabled real-time selection when the collector is unavailable.
- Preservation of saved collection mode during service outages.
- Improved collector installation and removal documentation.
- Persistent systemd restart attempts during temporary startup failures.

### Tested

- Continuous real-time collection.
- Standard background collection.
- Collection mode switching.
- Manual measurement collection.
- Duplicate and overlapping collection prevention.
- Graceful collector shutdown.
- Automatic process crash recovery.
- MQTT connection failure and recovery.
- Unexpected MQTT connection loss and recovery.
- All 47 measurement conversion tests.
- Clean application installation from a GitHub release.
- Automatic standard collection without a persistent collector.
- Collector installation and removal scripts.
- Collection mode preservation during service interruptions.
- Switching from standby to real-time without restarting the collector.
- Full server reboot and automatic collection recovery.

## 0.2.0

- Persistent real-time MQTT collection.
- Automatic MQTT reconnection.
- MPPT solar charger measurement mappings.
- Solar charging state and error decoding.
- Energy overview dashboard.
- Organised live, daily and lifetime statistics.
- Battery charging and discharging status indicators.

## 0.1.0

- Initial development version.
- Configurable MQTT broker connection.
- MQTT connection testing.
- Automatic device discovery.
- Custom measurement configuration.
- Automatic background collection.
- Live monitoring dashboard.
- Measurement freshness indicators.
