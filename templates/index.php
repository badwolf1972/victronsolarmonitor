<?php
style('victronsolarmonitor', 'monitor-dashboard');
script('victronsolarmonitor', 'dashboard');
script('victronsolarmonitor', 'history-export');
script('victronsolarmonitor', 'history-chart');
script('victronsolarmonitor', 'history-dashboard');
script('victronsolarmonitor', 'history-reports');
script('victronsolarmonitor', 'history-report-ui');
?>

<div id="app-content">
    <div id="vsm-dashboard">

        <header class="vsm-header">
            <h1>Victron Solar Monitor</h1>
            <p>Solar energy and battery monitoring</p>
        </header>

        <div id="vsm-dashboard-status"
             class="vsm-status"
             role="status">
            Loading monitoring data...
        </div>

        <div id="vsm-dashboard-devices"></div>

        <?php require __DIR__ . '/history-dashboard.php'; ?>

        <?php require __DIR__ . '/history-reports.php'; ?>

        <footer class="vsm-footer">
            Dashboard refreshes automatically every 5 seconds.
        </footer>

    </div>
</div>
