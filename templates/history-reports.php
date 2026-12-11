<section id="vsm-energy-reports"
         class="vsm-history-dashboard">

    <h2>Historical performance reports</h2>

    <p>
        Compare monthly and annual energy performance
        and recorded measurement statistics.
    </p>

    <form id="vsm-report-form">

        <div class="vsm-history-controls">

            <label>
                Measurement
                <select id="vsm-report-metric" required>
                    <option value="">Loading measurements...</option>
                </select>
            </label>

            <label>
                Reporting year
                <select id="vsm-report-year"></select>
            </label>

            <label>
                Comparison year
                <select id="vsm-report-previous"></select>
            </label>

        </div>

        <div class="vsm-history-actions">

            <button type="submit"
                    id="vsm-report-load"
                    class="primary">
                Generate report
            </button>

            <button type="button"
                    id="vsm-report-refresh">
                Refresh measurements
            </button>

        </div>

    </form>

    <div id="vsm-report-status" role="status">
        Loading reporting measurements...
    </div>

    <div id="vsm-report-results" hidden>

        <div class="vsm-history-actions">
            <button type="button"
                    id="vsm-report-export">
                Export report (CSV)
            </button>
        </div>

        <h3 id="vsm-report-title"></h3>

        <div id="vsm-report-summary"
             class="vsm-history-statistics"></div>

        <div id="vsm-report-chart"
             class="vsm-history-chart"></div>

        <h3>Monthly breakdown</h3>

        <div class="vsm-report-table-container">

            <table class="vsm-report-table">

                <thead id="vsm-report-table-head"></thead>

                <tbody id="vsm-report-table-body"></tbody>

            </table>

        </div>

        <p id="vsm-report-quality"></p>

    </div>

    <p class="vsm-history-note">
        Reports use completed UTC daily summaries.
        Today's incomplete daily summary is excluded.
        Energy totals represent recorded counter changes,
        not estimated consumption during missing periods.
        Measurements with different identities are reported separately.
    </p>

</section>
