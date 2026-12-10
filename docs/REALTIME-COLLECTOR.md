# Real-time MQTT Collector

Victron Solar Monitor supports two collection modes.

## Standard mode

Measurements are collected periodically through Nextcloud
background jobs.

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

## Systemd installation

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

    sudo systemctl disable --now victronsolarmonitor.service
    sudo rm /etc/systemd/system/victronsolarmonitor.service
    sudo systemctl daemon-reload

## Author

Martin Cooper
