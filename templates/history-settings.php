<section id="vsm-history">

    <h2>Historical data collection</h2>

    <p>Record historical solar, battery and energy measurements
        for graphs, reports and long-term comparisons.</p>

    <form id="vsm-history-form">

        <fieldset id="vsm-history-fields" disabled>

            <div class="vsm-check">
                <label>
                    <input type="checkbox" id="vsm-history-enabled">
                    Enable historical data recording
                </label>

                <p>Disabling recording preserves existing history
                    and pauses aggregation and automatic retention.</p>
            </div>

            <div class="vsm-field">
                <label for="vsm-history-interval">
                    Recording interval
                </label>

                <select id="vsm-history-interval">
                    <option value="5">5 seconds</option>
                    <option value="10">10 seconds</option>
                    <option value="15">15 seconds</option>
                    <option value="30">30 seconds</option>
                    <option value="60">1 minute (default)</option>
                    <option value="120">2 minutes</option>
                    <option value="300">5 minutes</option>
                    <option value="600">10 minutes</option>
                    <option value="900">15 minutes</option>
                </select>

                <p>Standard collection records only when its
                    scheduled collection job runs. Shorter intervals
                    are most useful with real-time collection.</p>
            </div>

            <div class="vsm-field">
                <label for="vsm-history-raw">
                    Raw measurement retention (days)
                </label>

                <input type="number" id="vsm-history-raw"
                       min="1" max="365" step="1" required>

                <p>Keep individual measurements for 1 to 365 days.
                    Default: 30 days.</p>
            </div>

            <div class="vsm-field">
                <label for="vsm-history-hourly">
                    Hourly summary retention (days)
                </label>

                <input type="number" id="vsm-history-hourly"
                       min="1" max="3650" step="1" required>

                <p>Keep hourly summaries for 1 to 3650 days.
                    Default: 365 days.</p>
            </div>

            <div class="vsm-field">
                <label for="vsm-history-daily">
                    Daily summary retention (days)
                </label>

                <input type="number" id="vsm-history-daily"
                       min="0" max="36500" step="1" required>

                <p>Enter 0 to retain daily summaries indefinitely.
                    Default: 0.</p>
            </div>

            <div class="vsm-check">
                <label>
                    <input type="checkbox" id="vsm-history-retained">
                    Include retained MQTT measurements
                </label>

                <p>Retained messages may contain older measurements.
                    Leave disabled unless your MQTT configuration
                    requires them.</p>
            </div>

            <div class="vsm-history-warning">
                <strong>Data retention</strong>

                <p>Reducing retention periods can permanently remove
                    older historical data. Raw measurements are
                    protected until hourly aggregation completes,
                    and hourly summaries are protected until daily
                    aggregation completes.</p>
            </div>

            <div class="vsm-actions">
                <button type="submit" class="primary"
                        id="vsm-history-save">
                    Save historical settings
                </button>
            </div>

        </fieldset>

        <p id="vsm-history-result"
           role="status"
           aria-live="polite">Loading historical settings...</p>

        <p class="vsm-help">
            Historical summaries use UTC time boundaries.
            Shorter recording intervals require more database storage.
        </p>

    </form>

    <?php require __DIR__ . '/history-estimate.php'; ?>

</section>
