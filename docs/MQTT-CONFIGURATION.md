# MQTT Configuration

Victron Solar Monitor supports configurable MQTT connections
and does not require Home Assistant.

## Broker settings

The following settings are available:

- Broker hostname or IP address
- Broker port
- Optional username
- Optional password
- TLS encryption

Common MQTT ports are:

- 1883: Unencrypted MQTT
- 8883: MQTT over TLS

Actual port numbers depend on your broker configuration.

Save the broker settings before using the Test connection button.

Broker passwords are stored using Nextcloud's encryption
service and are not returned to the browser.

TLS connections require a trusted server certificate.
Self-signed certificates are not accepted by default.

## Device discovery

Device discovery listens for MQTT messages matching the
configured topic filters.

Common topic structures include:

    victron/#
    N/#
    solar/#
    grid_meter/#

Discovery is passive. Devices must publish messages while
the discovery scan is running.

Devices that publish infrequently may require additional
discovery attempts.

## Measurement profiles

### Generic MQTT

For custom MQTT publishers and other compatible devices.

### Victron Venus OS

For supported Venus OS MQTT topic structures and JSON
measurement payloads.

The broker or an external integration must make the
required measurements available.

### VE.Direct raw

For MQTT publishers that expose raw VE.Direct measurements.

### VE.Direct converted

For MQTT publishers that have already converted certain
VE.Direct measurements into engineering units.

Select the profile that matches your MQTT publisher.

## Measurement configuration

Individual measurements support:

- Enable or disable
- Custom display label
- Measurement unit
- Scaling multiplier
- Payload format
- Protected mapping

Supported payload formats include plain numeric values,
plain text and supported JSON value payloads.

For example, a raw voltage measurement of 26300 millivolts
can be converted to 26.3 volts using a multiplier of 0.001.

Always verify the publisher's units before applying scaling.

## Suggested mappings

The application can suggest labels, units and scaling
multipliers for recognised measurements.

Suggested mappings should be reviewed before saving.

Protected mappings are not overwritten when applying
automatic suggestions.

## Security

Use a dedicated MQTT account with read-only access to the
required measurement topics where possible.

Avoid exposing an unauthenticated MQTT broker directly
to the internet.

Victron Solar Monitor is a read-only monitoring application.
It does not send equipment control commands.

## Author

Martin Cooper
