<?php
style('victronsolarmonitor', 'dashboard');
?>

<div id="app-content">
    <div id="vsm-dashboard">

        <header class="vsm-header">
            <h1>Victron Solar Monitor</h1>
            <p>Solar energy and battery monitoring</p>
        </header>

        <div class="vsm-status">
            MQTT broker not configured
        </div>

        <div class="vsm-grid">

            <section class="vsm-card">
                <h2>Solar generation</h2>
                <div class="vsm-value">-- W</div>
                <p>Awaiting device configuration</p>
            </section>

            <section class="vsm-card">
                <h2>Battery charge</h2>
                <div class="vsm-value">-- %</div>
                <p>Awaiting device configuration</p>
            </section>

            <section class="vsm-card">
                <h2>Consumption</h2>
                <div class="vsm-value">-- W</div>
                <p>Awaiting device configuration</p>
            </section>

            <section class="vsm-card">
                <h2>Grid power</h2>
                <div class="vsm-value">-- W</div>
                <p>Awaiting device configuration</p>
            </section>

        </div>

    </div>
</div>
