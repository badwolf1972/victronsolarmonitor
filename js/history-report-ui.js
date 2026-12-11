(function () {
    'use strict';

    function init() {
        const panel = document.getElementById('vsm-energy-reports');

        if (!panel || panel.dataset.initialized) return;
        panel.dataset.initialized = '1';

        const reports = window.VSMHistoryReports;
        const get = id => document.getElementById('vsm-report-' + id);

        const form = get('form');
        const metric = get('metric');
        const year = get('year');
        const previous = get('previous');
        const load = get('load');
        const refresh = get('refresh');
        const status = get('status');
        const results = get('results');
        const summary = get('summary');
        const chart = get('chart');
        const title = get('title');
        const head = get('table-head');
        const body = get('table-body');
        const quality = get('quality');

        const months = [
            'Jan', 'Feb', 'Mar', 'Apr',
            'May', 'Jun', 'Jul', 'Aug',
            'Sep', 'Oct', 'Nov', 'Dec'
        ];

        const colours = ['#0082c9', '#e67e22'];

        let metrics = new Map();
        let busy = false;
        let generation = 0;
        let currentReport = null;

        function element(tag, text, className) {
            const node = document.createElement(tag);

            if (text !== undefined) node.textContent = text;
            if (className) node.className = className;

            return node;
        }

        function svgElement(tag, attributes, text) {
            const node = document.createElementNS(
                'http://www.w3.org/2000/svg',
                tag
            );

            for (const [key, value] of Object.entries(attributes)) {
                node.setAttribute(key, String(value));
            }

            if (text !== undefined) node.textContent = text;

            return node;
        }

        function format(value, unit = '') {
            if (!Number.isFinite(value)) return '—';

            return new Intl.NumberFormat(undefined, {
                maximumFractionDigits: 3
            }).format(value) + (unit ? ' ' + unit : '');
        }

        function signed(value, unit = '') {
            if (!Number.isFinite(value)) return '—';

            return (value > 0 ? '+' : '') +
                format(value, unit);
        }

        function setBusy(value) {
            busy = value;
            load.disabled = value || !metrics.size;
            refresh.disabled = value;
            metric.disabled = value;
            year.disabled = value;
            previous.disabled = value;
        }

        function invalidate() {
            generation++;
            currentReport = null;
            results.hidden = true;

            status.textContent =
                'Select Generate report to update the results.';
        }

        async function request(endpoint, params) {
            const response = await fetch(
                OC.generateUrl(
                    '/apps/victronsolarmonitor/api/history/' + endpoint
                ) + '?' + new URLSearchParams(params).toString(),
                {
                    credentials: 'same-origin',
                    cache: 'no-store',
                    headers: {
                        Accept: 'application/json',
                        requesttoken: OC.requestToken
                    }
                }
            );

            const data = await response.json();

            if (!response.ok || data.success !== true) {
                throw new Error(
                    data.message || 'Unable to retrieve report data.'
                );
            }

            return data;
        }

        function populateYears() {
            const selected = metrics.get(Number(metric.value));

            const currentYear = new Date().getUTCFullYear();

            const earliest = selected
                ? new Date(selected.created_at * 1000).getUTCFullYear()
                : currentYear;

            const firstYear = Math.max(
                1971,
                Math.min(currentYear - 1, earliest - 1)
            );

            const oldYear = year.value;
            const oldPrevious = previous.value;

            year.replaceChildren();
            previous.replaceChildren();

            for (let value = currentYear; value >= firstYear; value--) {
                for (const select of [year, previous]) {
                    const option = element('option', String(value));
                    option.value = String(value);
                    select.appendChild(option);
                }
            }

            year.value = [...year.options].some(
                option => option.value === oldYear
            ) ? oldYear : String(currentYear);

            previous.value = [...previous.options].some(
                option => option.value === oldPrevious
            ) ? oldPrevious : String(currentYear - 1);
        }

        async function loadMetrics() {
            if (busy) return;

            setBusy(true);

            status.textContent = 'Retrieving reporting measurements...';

            try {
                const next = new Map();
                const old = metric.value;

                let after = 0;

                for (let page = 0; page < 100; page++) {
                    const data = await request('metrics', {
                        after,
                        limit: 500
                    });

                    for (const item of data.metrics) {
                        next.set(item.id, item);
                    }

                    if (data.nextAfter === null) break;

                    if (data.nextAfter <= after || page === 99) {
                        throw new Error(
                            'Measurement pagination limit reached.'
                        );
                    }

                    after = data.nextAfter;
                }

                metrics = next;
                metric.replaceChildren();

                if (!metrics.size) {
                    const option = element(
                        'option',
                        'No recorded measurements'
                    );

                    option.value = '';
                    metric.appendChild(option);

                    status.textContent =
                        'No historical measurements available yet.';

                    return;
                }

                const sorted = [...metrics.values()].sort(
                    (a, b) =>
                        Number(b.metric_kind === 'counter') -
                        Number(a.metric_kind === 'counter') ||
                        a.device.localeCompare(b.device) ||
                        a.label.localeCompare(b.label) ||
                        a.id - b.id
                );

                for (const item of sorted) {
                    const option = element(
                        'option',
                        item.device + ' — ' + item.label +
                        (item.unit ? ' (' + item.unit + ')' : '') +
                        ' — #' + item.id
                    );

                    option.value = String(item.id);
                    metric.appendChild(option);
                }

                if (metrics.has(Number(old))) {
                    metric.value = old;
                }

                populateYears();

                status.textContent =
                    metrics.size + ' reporting measurements available.';

            } catch (error) {
                status.textContent = error.message;
            } finally {
                setBusy(false);
            }
        }

        async function fetchYear(metricId, selectedYear, kind, now) {
            const range = reports.yearRange(selectedYear);

            const data = await request('series', {
                metricId,
                resolution: 'daily',
                start: range.start,
                end: range.end,
                limit: 500
            });

            if (data.nextAfter !== null) {
                throw new Error(
                    'Unexpected annual report pagination.'
                );
            }

            return reports.annual(
                data.points,
                selectedYear,
                kind,
                now,
                data.completeBefore
            );
        }

        function card(label, value) {
            const node = element(
                'div',
                undefined,
                'vsm-history-stat'
            );

            node.appendChild(element('span', label));
            node.appendChild(element('strong', value));

            summary.appendChild(node);
        }

        function renderChart(current, baseline, key, unit) {
            chart.replaceChildren();

            const values = [
                ...current.months.map(month => month[key]),
                ...baseline.months.map(month => month[key])
            ].filter(Number.isFinite);

            if (!values.length) {
                chart.appendChild(element(
                    'p',
                    'No completed daily data for these years.'
                ));

                return;
            }

            let minimum = Math.min(0, ...values);
            let maximum = Math.max(0, ...values);

            if (minimum === maximum) maximum = minimum + 1;

            const width = 1000;
            const height = 340;
            const left = 85;
            const right = 20;
            const top = 25;
            const bottom = 45;

            const plotWidth = width - left - right;
            const plotHeight = height - top - bottom;
            const groupWidth = plotWidth / 12;

            const y = value =>
                top + (maximum - value) /
                (maximum - minimum) * plotHeight;

            const svg = svgElement('svg', {
                viewBox: `0 0 ${width} ${height}`,
                role: 'img',
                'aria-label': 'Monthly historical comparison'
            });

            for (let index = 0; index <= 5; index++) {
                const value = minimum +
                    (maximum - minimum) * index / 5;

                svg.appendChild(svgElement('line', {
                    x1: left,
                    x2: width - right,
                    y1: y(value),
                    y2: y(value),
                    class: 'vsm-history-gridline'
                }));

                svg.appendChild(svgElement('text', {
                    x: left - 10,
                    y: y(value) + 4,
                    'text-anchor': 'end',
                    class: 'vsm-history-axis'
                }, format(value)));
            }

            months.forEach((month, index) => {
                const center = left + groupWidth * (index + 0.5);

                svg.appendChild(svgElement('text', {
                    x: center,
                    y: height - 18,
                    'text-anchor': 'middle',
                    class: 'vsm-history-axis'
                }, month));

                [current, baseline].forEach((report, series) => {
                    const period = report.months[index];
                    const value = period[key];

                    if (!Number.isFinite(value)) return;

                    const barWidth = groupWidth * 0.3;

                    const position = center +
                        (series === 0 ? -barWidth - 2 : 2);

                    const bar = svgElement('rect', {
                        x: position,
                        y: Math.min(y(value), y(0)),
                        width: barWidth,
                        height: Math.max(
                            1,
                            Math.abs(y(value) - y(0))
                        ),
                        fill: colours[series],
                        opacity: period.allDaysRecorded ? 1 : 0.55,
                        rx: 2
                    });

                    bar.appendChild(svgElement(
                        'title',
                        {},
                        month + ' ' + report.year + ': ' +
                        format(value, unit) + ' — ' +
                        period.recordedDays + '/' +
                        period.calendarDays + ' days recorded'
                    ));

                    svg.appendChild(bar);
                });
            });

            chart.appendChild(svg);

            const legend = element(
                'div',
                undefined,
                'vsm-history-legend'
            );

            [current, baseline].forEach((report, index) => {
                const item = element('span', String(report.year));
                item.style.borderLeftColor = colours[index];
                legend.appendChild(item);
            });

            chart.appendChild(legend);

            chart.appendChild(element(
                'p',
                'Faded bars indicate incomplete calendar-day coverage.',
                'vsm-history-note'
            ));
        }

        function render(current, baseline, selected) {
            const counter = selected.metric_kind === 'counter';
            const key = counter ? 'counterDelta' : 'average';
            const unit = selected.unit || '';

            const comparison = reports.compare(
                current,
                baseline,
                selected.metric_kind
            );

            title.textContent =
                selected.label + ' — ' +
                current.year + ' versus ' + baseline.year;

            summary.replaceChildren();

            card(
                current.year +
                (counter ? ' recorded change' : ' average'),
                format(current[key], unit)
            );

            card(
                baseline.year +
                (counter ? ' recorded change' : ' average'),
                format(baseline[key], unit)
            );

            card(
                'Absolute difference',
                signed(comparison.absolute, unit)
            );

            card(
                'Percentage difference',
                signed(comparison.percent, '%')
            );

            card(
                current.year + ' recorded days',
                current.recordedDays + ' / ' +
                current.calendarDays
            );

            card(
                baseline.year + ' recorded days',
                baseline.recordedDays + ' / ' +
                baseline.calendarDays
            );

            if (counter) {
                card(
                    current.year + ' unallocated change',
                    format(current.unallocated, unit)
                );

                card(
                    current.year + ' resets / gaps',
                    current.resets + ' / ' + current.gaps
                );
            } else {
                card(
                    current.year + ' minimum',
                    format(current.minimum, unit)
                );

                card(
                    current.year + ' maximum',
                    format(current.maximum, unit)
                );
            }

            renderChart(current, baseline, key, unit);

            head.replaceChildren();
            body.replaceChildren();

            const header = element('tr');

            for (const label of [
                'Month',
                String(current.year),
                String(baseline.year),
                'Difference',
                'Change',
                current.year + ' days',
                baseline.year + ' days'
            ]) {
                const cell = element('th', label);
                cell.scope = 'col';
                header.appendChild(cell);
            }

            head.appendChild(header);

            for (let index = 0; index < 12; index++) {
                const a = current.months[index];
                const b = baseline.months[index];

                const change = reports.compare(
                    a,
                    b,
                    selected.metric_kind
                );

                const row = element('tr');

                const month = element('th', months[index]);
                month.scope = 'row';
                row.appendChild(month);

                for (const value of [
                    format(a[key], unit),
                    format(b[key], unit),
                    signed(change.absolute, unit),
                    signed(change.percent, '%'),
                    a.recordedDays + '/' + a.calendarDays,
                    b.recordedDays + '/' + b.calendarDays
                ]) {
                    row.appendChild(element('td', value));
                }

                body.appendChild(row);
            }

            quality.textContent =
                current.year + ': ' +
                current.missingDays + ' missing processed days, ' +
                current.pendingDays + ' days awaiting aggregation. ' +
                baseline.year + ': ' +
                baseline.missingDays + ' missing processed days, ' +
                baseline.pendingDays + ' days awaiting aggregation. ';

            if (!comparison.comparable) {
                quality.textContent +=
                    'Annual differences are withheld because the ' +
                    'periods do not meet the comparison criteria. ';
            }

            quality.textContent +=
                'Recorded days do not establish continuous coverage.';

            if (counter) {
                quality.textContent +=
                    ' Accepted counter transition duration: ' +
                    current.year + ' — ' +
                    format(current.coveredSeconds / 3600, 'hours') +
                    '; ' + baseline.year + ' — ' +
                    format(baseline.coveredSeconds / 3600, 'hours') +
                    '.';
            }

            results.hidden = false;
        }

        async function generate(event) {
            event.preventDefault();

            if (busy) return;

            const selected = metrics.get(Number(metric.value));

            if (!selected) return;

            const selectedYear = Number(year.value);
            const baselineYear = Number(previous.value);

            if (selectedYear === baselineYear) {
                status.textContent =
                    'Choose two different reporting years.';
                return;
            }

            const requestId = ++generation;
            const now = Math.floor(Date.now() / 1000);

            setBusy(true);
            results.hidden = true;

            status.textContent = 'Generating historical report...';

            try {
                const [current, baseline] = await Promise.all([
                    fetchYear(
                        selected.id,
                        selectedYear,
                        selected.metric_kind,
                        now
                    ),
                    fetchYear(
                        selected.id,
                        baselineYear,
                        selected.metric_kind,
                        now
                    )
                ]);

                if (requestId !== generation) return;

                render(current, baseline, selected);

                currentReport = {
                    current,
                    baseline,
                    metric: selected
                };

                status.textContent =
                    'Historical performance report generated.';

            } catch (error) {
                if (requestId === generation) {
                    status.textContent = error.message;
                }
            } finally {
                setBusy(false);
            }
        }

        metric.addEventListener('change', () => {
            populateYears();
            invalidate();
        });

        year.addEventListener('change', invalidate);
        previous.addEventListener('change', invalidate);

        get('export').addEventListener('click', () => {
            if (!currentReport || results.hidden || busy) return;

            try {
                const exporter = window.VSMHistoryExport;

                exporter.download(
                    exporter.report(
                        currentReport.current,
                        currentReport.baseline,
                        currentReport.metric
                    ),
                    exporter.filename([
                        'victron-report',
                        currentReport.metric.id,
                        currentReport.metric.label,
                        currentReport.current.year,
                        currentReport.baseline.year
                    ])
                );
            } catch (error) {
                status.textContent = 'Unable to export report.';
            }
        });

        form.addEventListener('submit', generate);

        refresh.addEventListener('click', () => {
            invalidate();
            loadMetrics();
        });

        loadMetrics();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
