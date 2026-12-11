<div id="vsm-history-estimate">

    <h3>Estimated historical storage</h3>

    <p id="vsm-estimate-status"
       role="status"
       aria-live="polite">Loading storage estimate...</p>

    <div id="vsm-estimate-content" hidden>

        <div class="vsm-estimate-grid">

            <div class="vsm-estimate-card">
                <span>Eligible numeric measurements</span>
                <strong id="vsm-estimate-measurements">—</strong>
            </div>

            <div class="vsm-estimate-card">
                <span>Collection mode</span>
                <strong id="vsm-estimate-mode">—</strong>
            </div>

            <div class="vsm-estimate-card">
                <span>Effective recording interval</span>
                <strong id="vsm-estimate-interval">—</strong>
            </div>

            <div class="vsm-estimate-card">
                <span>Raw readings per day</span>
                <strong id="vsm-estimate-raw-day">—</strong>
            </div>

            <div class="vsm-estimate-card">
                <span>Projected retained raw readings</span>
                <strong id="vsm-estimate-raw-total">—</strong>
            </div>

            <div class="vsm-estimate-card">
                <span>Projected retained hourly summaries</span>
                <strong id="vsm-estimate-hourly-total">—</strong>
            </div>

            <div class="vsm-estimate-card">
                <span>Daily summaries per year</span>
                <strong id="vsm-estimate-daily-year">—</strong>
            </div>

            <div class="vsm-estimate-card">
                <span>Daily summary retention</span>
                <strong id="vsm-estimate-daily-total">—</strong>
            </div>

        </div>

        <p id="vsm-estimate-note"></p>

        <p class="vsm-help">
            Estimates use saved device and collection settings,
            together with the historical settings currently selected
            above. They assume continuous reporting and successful
            aggregation.
        </p>

        <p class="vsm-help">
            These are projected database row counts, not actual
            database usage. Existing history, configuration changes,
            database indexes and delayed retention can affect
            storage requirements.
        </p>

    </div>

    <button type="button" id="vsm-estimate-refresh">
        Refresh estimate
    </button>

</div>
