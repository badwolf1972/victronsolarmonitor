<section id="vsm-history-dashboard"
         class="vsm-history-dashboard">

    <h2>Historical monitoring</h2>

    <p>
        Explore recorded measurements and compare
        performance over time.
    </p>

    <form id="vsm-history-query">

        <div class="vsm-history-controls">

            <label>
                Measurement
                <select id="vsm-history-metric" required>
                    <option value="">Loading measurements...</option>
                </select>
            </label>

            <label>
                Date range
                <select id="vsm-history-preset">
                    <option value="1">Today</option>
                    <option value="7" selected>Last 7 days</option>
                    <option value="30">Last 30 days</option>
                    <option value="90">Last 90 days</option>
                    <option value="365">Last 365 days</option>
                    <option value="custom">Custom range</option>
                </select>
            </label>

            <label>
                From (UTC)
                <input id="vsm-history-from"
                       type="date" required>
            </label>

            <label>
                To (UTC, inclusive)
                <input id="vsm-history-to"
                       type="date" required>
            </label>

            <label>
                Resolution
                <select id="vsm-history-resolution">
                    <option value="raw">Raw readings</option>
                    <option value="hourly" selected>Hourly</option>
                    <option value="daily">Daily</option>
                </select>
            </label>

            <label>
                Display
                <select id="vsm-history-display">
                    <option value="average">Average</option>
                    <option value="range">Minimum / maximum</option>
                    <option value="last">Last reading</option>
                    <option value="counterDelta">Counter change</option>
                </select>
            </label>

        </div>

        <div class="vsm-history-actions">
            <button type="submit"
                    class="primary"
                    id="vsm-history-load">
                Load history
            </button>

            <button type="button"
                    id="vsm-history-refresh-metrics">
                Refresh measurements
            </button>
        </div>

    </form>

    <div id="vsm-history-status"
         role="status"
         aria-live="polite">
        Loading historical measurements...
    </div>

    <div id="vsm-history-results" hidden>

        <div class="vsm-history-actions">
            <button type="button"
                    id="vsm-history-export">
                Export readings (CSV)
            </button>
        </div>

        <div id="vsm-history-statistics"
             class="vsm-history-statistics"></div>

        <div id="vsm-history-chart"
             class="vsm-history-chart"></div>

        <div id="vsm-history-detail"
             class="vsm-history-detail"
             aria-live="polite">
            Select a point on the graph to inspect its value.
        </div>

        <p id="vsm-history-coverage"></p>

    </div>

    <p class="vsm-history-note">
        Historical summaries use UTC boundaries.
        Missing readings are not treated as zero.
        Counter changes exclude unallocated increases
        across extended data gaps.
    </p>

</section>
