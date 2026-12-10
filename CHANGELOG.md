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

### Improved

- Automatic recovery following collector process failure.
- Coordination between collection modes.
- MQTT connection failure handling.
- Collector status reporting during interruptions.
- Lifetime energy display formatting.
- Battery time since full charge formatting.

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
