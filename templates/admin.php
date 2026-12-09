<?php
style('victronsolarmonitor', 'admin');
script('victronsolarmonitor', 'admin');
script('victronsolarmonitor', 'discovery');
script('victronsolarmonitor', 'measurement-mapping');
script('victronsolarmonitor', 'devices');
?>

<div id="vsm-admin" class="section">

    <h2>Victron Solar Monitor</h2>

    <p>Configure the MQTT broker used to receive
       solar and battery monitoring data.</p>

    <form id="vsm-mqtt-form">

        <div class="vsm-field">
            <label for="vsm-host">MQTT server address</label>
            <input type="text" id="vsm-host"
                   placeholder="IP address or hostname"
                   value="<?php p($_['host']); ?>"
                   required>
        </div>

        <div class="vsm-field">
            <label for="vsm-port">MQTT port</label>
            <input type="number" id="vsm-port"
                   min="1" max="65535"
                   value="<?php p($_['port']); ?>"
                   required>
        </div>

        <div class="vsm-field">
            <label for="vsm-username">Username (optional)</label>
            <input type="text" id="vsm-username"
                   autocomplete="off"
                   value="<?php p($_['username']); ?>">
        </div>

        <div class="vsm-field">
            <label for="vsm-password">Password (optional)</label>
            <input type="password" id="vsm-password"
                   autocomplete="new-password"
                   placeholder="<?php
                       p($_['hasPassword']
                           ? 'Password saved'
                           : 'No password configured');
                   ?>">
            <p>Leave blank to retain the saved password.</p>
        </div>

        <div class="vsm-check">
            <label>
                <input type="checkbox" id="vsm-clear-password">
                Remove saved password
            </label>
        </div>

        <div class="vsm-check">
            <label>
                <input type="checkbox" id="vsm-tls"
                    <?php if ($_['tls']) { ?>checked<?php } ?>>
                Enable TLS encryption
            </label>
            <p>Certificate and hostname verification
               are always enabled when using TLS.</p>
        </div>

        <div class="vsm-actions">
            <button type="submit" class="primary"
                    id="vsm-save">
                Save settings
            </button>

            <button type="button" id="vsm-test">
                Test connection
            </button>
        </div>

        <p id="vsm-result" role="status"
           aria-live="polite"></p>

        <p class="vsm-help">
            Save your settings before testing the connection.
            This application does not control your equipment.
        </p>

    </form>

    <section id="vsm-discovery">

        <h2>MQTT device discovery</h2>

        <p>Scan the configured MQTT broker to discover
           solar equipment and available measurements.</p>

        <div class="vsm-field">
            <label for="vsm-discovery-filters">
                MQTT topic filters
            </label>

            <textarea id="vsm-discovery-filters"
                      rows="5">victron/#
N/#
solar/#
grid_meter/#</textarea>

            <p>Enter one MQTT topic filter per line.
               Custom topic filters are supported.</p>
        </div>

        <button type="button" class="primary"
                id="vsm-discover">
            Discover devices
        </button>

        <p id="vsm-discovery-status"
           role="status"
           aria-live="polite"></p>

        <div id="vsm-discovery-results"></div>

        <p class="vsm-help">
            Discovery listens for MQTT messages for
            approximately 10 seconds. No equipment
            control commands are transmitted.
        </p>

    </section>

    <section id="vsm-monitored-devices">

        <h2>Device configuration</h2>

        <p>Configure discovered devices and select the measurements you want
           Victron Solar Monitor to record and display.</p>

        <p>Configure friendly names, units and multipliers.
           Previously saved devices are retained during
           subsequent discovery scans.</p>

        <div id="vsm-device-config"></div>

        <div class="vsm-actions">
            <button type="button" class="primary"
                    id="vsm-save-devices" disabled>
                Save device configuration
            </button>
        </div>

        <p id="vsm-device-status"
           role="status"
           aria-live="polite"></p>

        <p class="vsm-help">
            The multiplier converts the raw MQTT value into
            the desired measurement unit. Preview values
            are based on the most recent discovery scan.
        </p>

    </section>

</div>
