# Real-time MQTT Collector

Victron Solar Monitor supports two collection modes.

## Standard mode

Measurements are collected automatically approximately every
five minutes when Nextcloud uses its recommended cron schedule.

A separate persistent collector service is not required.

Nextcloud cron is recommended for reliable scheduling.

## Real-time mode

A persistent MQTT connection collects measurements and
normally publishes dashboard snapshots approximately
every five seconds.

The collector operates independently of browser sessions.

## Requirements

- PHP CLI compatible with the Nextcloud installation
- PHP PCNTL extension
- Renewable shared collection locking
- Access to the configured MQTT broker
- A suitable service manager

Redis is the recommended shared locking backend.

## Manual collector operation

From the Nextcloud installation directory:

    sudo -u www-data php occ victronsolarmonitor:stream

The collector must run using the appropriate Nextcloud
web server account.

Only one persistent collector instance should be running.

## Automatic systemd installation

The application includes an installer for Linux servers
using systemd.

Run the following command from the installed application
directory:

    sudo bash scripts/install-collector.sh /var/www/nextcloud /usr/bin/php8.4 www-data

Adjust the three arguments to match your server:

- Nextcloud installation directory
- PHP CLI executable
- Nextcloud web server account

The installer validates the environment, creates the service,
enables automatic startup at boot and starts the collector.

Existing service configurations are not overwritten.

Once the collector is detected, the Real-time collection
option becomes available automatically in the administration
interface.

Select Real-time collection and save the settings.

## Manual systemd installation

The following example assumes:

- Nextcloud directory: /var/www/nextcloud
- PHP executable: /usr/bin/php8.4
- Web server account: www-data

Adjust these values for your installation.

Create:

    /etc/systemd/system/victronsolarmonitor.service

With the following contents:

    [Unit]
    Description=Nextcloud Victron Solar Monitor MQTT Collector
    After=network-online.target
    Wants=network-online.target
    StartLimitIntervalSec=0

    [Service]
    Type=simple
    User=www-data
    Group=www-data
    WorkingDirectory=/var/www/nextcloud
    ExecStart=/usr/bin/php8.4 /var/www/nextcloud/occ victronsolarmonitor:stream
    Restart=always
    RestartSec=5
    TimeoutStopSec=30
    KillSignal=SIGTERM
    NoNewPrivileges=true

    [Install]
    WantedBy=multi-user.target

Reload systemd and enable the service:

    sudo systemctl daemon-reload
    sudo systemctl enable --now victronsolarmonitor.service

Open the Victron Solar Monitor administration interface
and select Real-time collection.

Save the collection mode.

## Service management

Check service status:

    sudo systemctl status victronsolarmonitor.service

View recent logs:

    sudo journalctl -u victronsolarmonitor.service -n 50

Follow live logs:

    sudo journalctl -u victronsolarmonitor.service -f

Stop the service:

    sudo systemctl stop victronsolarmonitor.service

Restart the service:

    sudo systemctl restart victronsolarmonitor.service

## Collector health

The administration interface displays:

- Collector state
- MQTT connection status
- Shared locking availability
- Heartbeat age
- Active subscriptions
- Measurements received
- MQTT message count

Command-line status is also available:

    sudo -u www-data php occ victronsolarmonitor:status

## Automatic recovery

The collector automatically retries failed MQTT connections.

Retry delays increase progressively from five seconds
to a maximum of sixty seconds.

Successful measurement collection resets the retry delay.

Heartbeat monitoring and renewable locking help prevent
duplicate collectors and overlapping collection operations.

When managed by systemd, the collector can automatically
restart following unexpected process termination.

The saved collection mode is preserved during server reboots,
MQTT outages and temporary collector failures.

The application does not automatically fall back to standard
collection when the real-time collector is unavailable.

Real-time collection resumes automatically when the collector
and its required services recover.

## Switching collection modes

Collection modes can be changed through the administration
interface.

When standard mode is selected, the persistent collector
enters standby and releases its collection lock.

When real-time mode is selected again, the collector
resumes operation without requiring a service restart.

## Uninstalling the collector service

Switch the application to standard mode before removing
the persistent collector service.

From the installed application directory, run:

    sudo bash scripts/uninstall-collector.sh /var/www/nextcloud /usr/bin/php8.4 www-data

Use the same arguments supplied to the installer.

The removal script refuses to remove the collector while
real-time collection is selected.

MQTT settings and monitored device configurations are preserved.

Alternatively, the service can be removed manually:

    sudo systemctl disable --now victronsolarmonitor.service
    sudo rm /etc/systemd/system/victronsolarmonitor.service
    sudo systemctl daemon-reload

## Author

Martin Cooper
