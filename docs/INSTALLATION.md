# Installation

## Requirements

- Nextcloud 35
- A PHP version supported by Nextcloud 35
- Access to an MQTT broker
- Redis or a compatible renewable shared locking backend
- Nextcloud background jobs configured correctly
- PHP PCNTL extension for optional real-time collection

The application has been tested on Ubuntu with Nextcloud 35,
PHP 8.4, Redis, Mosquitto and systemd.

## Nextcloud App Store installation

Once available in the Nextcloud App Store:

1. Sign in as a Nextcloud administrator.
2. Open the Apps section.
3. Search for Victron Solar Monitor.
4. Download and enable the application.
5. Open Administration settings.
6. Select Victron Solar Monitor.

## Manual installation

Download the packaged application from the GitHub releases
page.

Extract the victronsolarmonitor directory into your Nextcloud
apps directory.

Ensure the application files have the correct ownership and
permissions for your Nextcloud installation.

Enable the application using the Nextcloud Apps interface
or the OCC command:

    sudo -u www-data php occ app:enable victronsolarmonitor

Run OCC commands from your Nextcloud installation directory.

Adjust the PHP executable and web server account to match
your installation.

## Installing from source

When installing directly from the Git repository, Composer
dependencies must be installed:

    composer install --no-dev --prefer-dist --optimize-autoloader

Official packaged releases include the required dependencies.

## Shared caching and locking

The current application requires a renewable shared locking
backend for both standard and real-time collection.

Redis is the recommended backend.

Configure Redis according to the official Nextcloud
administration documentation:

https://docs.nextcloud.com/server/latest/admin_manual/configuration_server/caching_configuration.html

A local-only cache such as APCu is not sufficient for the
application's shared collection locking requirements.

Do not replace an existing working Nextcloud cache
configuration without reviewing your server requirements.

## Initial configuration

1. Open the Victron Solar Monitor administration page.
2. Enter the MQTT broker connection details.
3. Save the broker configuration.
4. Test the connection.
5. Discover available MQTT devices.
6. Configure and enable the required measurements.
7. Save the monitored device configuration.
8. Select the preferred collection mode.
9. Open the monitoring dashboard.

Standard collection automatically updates measurements
approximately every five minutes when Nextcloud uses its
recommended cron schedule. No additional collector service
is required.

Real-time collection updates measurements approximately
every five seconds and requires the optional persistent
collector service.

The application includes systemd installation and removal
scripts in the scripts directory.

Real-time selection is unavailable until a running collector
is detected, unless real-time mode is already selected.

See [REALTIME-COLLECTOR.md](REALTIME-COLLECTOR.md) for instructions.

## Updating

Back up your Nextcloud installation before updating.

If a real-time collector service is installed, stop it before
manually replacing application files.

Complete the Nextcloud application update before restarting
the collector service.

## Author

Martin Cooper
