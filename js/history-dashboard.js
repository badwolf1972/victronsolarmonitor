(function () {
    'use strict';

    function init() {
        const panel = document.getElementById(
            'vsm-history-dashboard'
        );

        if (!panel || panel.dataset.initialized) return;
        panel.dataset.initialized = '1';

        const chart = window.VSMHistoryChart;
        const get = id => document.getElementById('vsm-history-' + id);

        const form = get('query');
        const metric = get('metric');
        const preset = get('preset');
        const from = get('from');
        const to = get('to');
        const resolution = get('resolution');
        const display = get('display');
        const load = get('load');
        const refreshMetrics = get('refresh-metrics');
        const status = get('status');
        const results = get('results');
        const statistics = get('statistics');
        const chartBox = get('chart');
        const detail = get('detail');
        const coverage = get('coverage');

        const svgNS = 'http://www.w3.org/2000/svg';
        const colours = ['#0082c9', '#e67e22'];

        let metrics = new Map();
        let current = null;
        let generation = 0;
        let busy = false;

        const format = value =>
            value === null || !Number.isFinite(value)
                ? 'Unavailable'
                : new Intl.NumberFormat(undefined, {
                    maximumFractionDigits: 4
                }).format(value);

        const utc = timestamp =>
            new Date(timestamp * 1000)
                .toISOString()
                .replace('T', ' ')
                .slice(0, 16) + ' UTC';

        function element(tag, text, className) {
            const node = document.createElement(tag);
            if (text !== undefined) node.textContent = text;
            if (className) node.className = className;
            return node;
        }

        function svgElement(tag, attributes, text) {
            const node = document.createElementNS(svgNS, tag);

            for (const [key, value] of Object.entries(attributes)) {
                node.setAttribute(key, String(value));
            }

            if (text !== undefined) node.textContent = text;

            return node;
        }

        async function request(endpoint, params) {
            const query = new URLSearchParams(params);

            const response = await fetch(
                OC.generateUrl(
                    '/apps/victronsolarmonitor/api/history/' + endpoint
                ) + '?' + query.toString(),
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
                    data.message || 'Historical request failed.'
                );
            }

            return data;
        }

        function applyPreset() {
            if (preset.value === 'custom') return;

            const today = new Date();
            const first = new Date(today);

            first.setUTCDate(
                first.getUTCDate() - Number(preset.value) + 1
            );

            from.value = first.toISOString().slice(0, 10);
            to.value = today.toISOString().slice(0, 10);

            resolution.value =
                Number(preset.value) > 30 ? 'daily' : 'hourly';

            updateDisplay();
        }

        function updateDisplay() {
            const selected = metrics.get(Number(metric.value));
            const raw = resolution.value === 'raw';
            const counter = selected &&
                selected.metric_kind === 'counter';

            for (const option of display.options) {
                option.disabled = raw ||
                    (option.value === 'counterDelta' && !counter);
            }

            display.disabled = raw;

            if (!raw &&
                display.selectedOptions[0] &&
                display.selectedOptions[0].disabled) {
                display.value = 'average';
            }
        }

        function invalidate() {
            generation++;
            current = null;
            results.hidden = true;
            status.textContent = 'Select Load history to update the graph.';
        }

        async function loadMetrics() {
            if (busy) return;

            busy = true;
            refreshMetrics.disabled = true;
            load.disabled = true;

            const previous = metric.value;

            try {
                const nextMetrics = new Map();
                let after = 0;

                for (let page = 0; page < 100; page++) {
                    const data = await request('metrics', {
                        after,
                        limit: 500
                    });

                    for (const item of data.metrics) {
                        nextMetrics.set(item.id, item);
                    }

                    if (data.nextAfter === null) break;

                    if (data.nextAfter <= after || page === 99) {
                        throw new Error(
                            'Measurement pagination limit reached.'
                        );
                    }

                    after = data.nextAfter;
                }

                metrics = nextMetrics;
                metric.replaceChildren();

                if (!metrics.size) {
                    metric.appendChild(
                        element('option', 'No recorded measurements')
                    );

                    metric.options[0].value = '';

                    status.textContent =
                        'No history recorded yet. Enable historical ' +
                        'recording in administration settings.';

                    return;
                }

                const sorted = [...metrics.values()].sort(
                    (a, b) =>
                        a.device.localeCompare(b.device) ||
                        a.label.localeCompare(b.label) ||
                        a.id - b.id
                );

                const groups = new Map();

                for (const item of sorted) {
                    if (!groups.has(item.device)) {
                        const group = element('optgroup');
                        group.label = item.device;
                        groups.set(item.device, group);
                        metric.appendChild(group);
                    }

                    const option = element(
                        'option',
                        item.label +
                        (item.unit ? ' (' + item.unit + ')' : '') +
                        ' — #' + item.id
                    );

                    option.value = String(item.id);
                    groups.get(item.device).appendChild(option);
                }

                if (metrics.has(Number(previous))) {
                    metric.value = previous;
                }

                updateDisplay();

                status.textContent =
                    metrics.size + ' historical measurements available.';

            } catch (error) {
                status.textContent = error.message;
            } finally {
                busy = false;
                refreshMetrics.disabled = false;
                load.disabled = !metrics.size;
            }
        }

        function addStatistic(label, value, unit = '') {
            const card = element('div', undefined, 'vsm-history-stat');

            card.appendChild(element('span', label));
            card.appendChild(element(
                'strong',
                format(value) +
                    (value !== null && unit ? ' ' + unit : '')
            ));

            statistics.appendChild(card);
        }

        function render() {
            if (!current) return;

            const data = current;
            const unit = data.metric.unit || '';

            const stats = chart.statistics(
                data.points,
                data.resolution
            );

            statistics.replaceChildren();

            addStatistic('Recorded samples', stats.count);
            addStatistic('Minimum', stats.minimum, unit);
            addStatistic('Maximum', stats.maximum, unit);
            addStatistic('Average', stats.average, unit);

            if (data.metric.metric_kind === 'counter' &&
                data.resolution !== 'raw') {
                addStatistic('Recorded change', stats.counterDelta, unit);
                addStatistic('Counter resets', stats.resets);
                addStatistic('Data gaps', stats.gaps);
                addStatistic('Unallocated change', stats.unallocated, unit);
            }

            coverage.textContent =
                data.points.length + ' recorded points. ' +
                'Averages are sample-weighted.';

            if (data.completeBefore !== null &&
                data.completeBefore < data.end) {
                coverage.textContent +=
                    ' Aggregation is complete before ' +
                    utc(data.completeBefore) +
                    '; newer summaries are not included.';
            }

            if (data.metric.metric_kind === 'counter' &&
                data.resolution !== 'raw') {
                coverage.textContent +=
                    ' Accepted counter transition duration: ' +
                    format(stats.coveredSeconds / 3600) +
                    ' hours. Counter totals may be incomplete.';
            }

            chartBox.replaceChildren();

            const lines = chart.series(
                data.points,
                data.resolution,
                display.value
            );

            const bounds = chart.bounds(lines);

            results.hidden = false;

            if (!bounds) {
                chartBox.appendChild(element(
                    'p',
                    'No recorded values for this selection.'
                ));
                return;
            }

            const width = 1000;
            const height = 360;
            const left = 88;
            const right = 24;
            const top = 24;
            const bottom = 62;

            const plotWidth = width - left - right;
            const plotHeight = height - top - bottom;

            const x = timestamp =>
                left + (timestamp - data.start) /
                (data.end - data.start) * plotWidth;

            const y = value =>
                top + (bounds.maximum - value) /
                (bounds.maximum - bounds.minimum) * plotHeight;

            const svg = svgElement('svg', {
                viewBox: '0 0 ' + width + ' ' + height,
                role: 'img',
                'aria-label': data.metric.label + ' historical graph'
            });

            for (let i = 0; i <= 5; i++) {
                const value = bounds.minimum +
                    (bounds.maximum - bounds.minimum) * i / 5;

                const position = y(value);

                svg.appendChild(svgElement('line', {
                    x1: left,
                    x2: width - right,
                    y1: position,
                    y2: position,
                    class: 'vsm-history-gridline'
                }));

                svg.appendChild(svgElement('text', {
                    x: left - 10,
                    y: position + 4,
                    'text-anchor': 'end',
                    class: 'vsm-history-axis'
                }, format(value)));
            }

            for (let i = 0; i <= 4; i++) {
                const timestamp = data.start +
                    (data.end - data.start) * i / 4;

                svg.appendChild(svgElement('text', {
                    x: x(timestamp),
                    y: height - bottom + 24,
                    'text-anchor': i === 0 ? 'start' :
                        i === 4 ? 'end' : 'middle',
                    class: 'vsm-history-axis'
                }, utc(timestamp).slice(0, 10)));
            }

            const maximumGap = {
                raw: 1800,
                hourly: 3600,
                daily: 86400
            }[data.resolution];

            lines.forEach((line, index) => {
                const colour = colours[index];

                for (const segment of chart.segments(
                    line.points,
                    maximumGap
                )) {
                    if (segment.length === 1) {
                        svg.appendChild(svgElement('circle', {
                            cx: x(segment[0].timestamp),
                            cy: y(segment[0].value),
                            r: 3,
                            fill: colour
                        }));
                        continue;
                    }

                    svg.appendChild(svgElement('polyline', {
                        points: segment.map(point =>
                            x(point.timestamp) + ',' + y(point.value)
                        ).join(' '),
                        fill: 'none',
                        stroke: colour,
                        'stroke-width': 2,
                        'vector-effect': 'non-scaling-stroke'
                    }));
                }
            });

            const cursor = svgElement('line', {
                y1: top,
                y2: height - bottom,
                stroke: 'currentColor',
                'stroke-dasharray': '4 4',
                visibility: 'hidden'
            });

            svg.appendChild(cursor);

            function inspect(event) {
                const rect = svg.getBoundingClientRect();
                if (!rect.width) return;

                const position =
                    (event.clientX - rect.left) / rect.width * width;

                const timestamp = data.start +
                    (position - left) / plotWidth *
                    (data.end - data.start);

                let low = 0;
                let high = data.points.length - 1;

                while (low < high) {
                    const middle = Math.floor((low + high) / 2);

                    if (data.points[middle].timestamp < timestamp) {
                        low = middle + 1;
                    } else {
                        high = middle;
                    }
                }

                let index = low;

                if (index > 0 &&
                    Math.abs(data.points[index - 1].timestamp - timestamp) <
                    Math.abs(data.points[index].timestamp - timestamp)) {
                    index--;
                }

                const point = data.points[index];
                if (!point) return;

                cursor.setAttribute('x1', x(point.timestamp));
                cursor.setAttribute('x2', x(point.timestamp));
                cursor.setAttribute('visibility', 'visible');

                detail.textContent = utc(point.timestamp) + ' — ' +
                    lines.map(line =>
                        line.label + ': ' +
                        format(line.points[index].value) +
                        (unit ? ' ' + unit : '')
                    ).join(' | ');
            }

            svg.addEventListener('pointermove', inspect);
            svg.addEventListener('click', inspect);

            chartBox.appendChild(svg);

            const legend = element(
                'div',
                undefined,
                'vsm-history-legend'
            );

            lines.forEach((line, index) => {
                const item = element('span', line.label);
                item.style.borderLeftColor = colours[index];
                legend.appendChild(item);
            });

            chartBox.appendChild(legend);

            detail.textContent =
                'Move over or tap the graph to inspect readings.';
        }

        async function loadHistory(event) {
            event.preventDefault();

            if (busy || !metric.value) return;

            const requestId = ++generation;

            busy = true;
            load.disabled = true;
            refreshMetrics.disabled = true;
            results.hidden = true;
            current = null;

            status.textContent = 'Retrieving historical readings...';

            try {
                const range = chart.dateRange(from.value, to.value);
                const selectedResolution = resolution.value;

                const maximumDays = {
                    raw: 31,
                    hourly: 366,
                    daily: 36600
                }[selectedResolution];

                if (range.end - range.start > maximumDays * 86400) {
                    throw new Error(
                        'Select a shorter range or a coarser resolution.'
                    );
                }

                const points = [];
                const selectedMetric = metric.value;
                let after = 0;
                let metadata = null;

                for (let page = 0; page < 20; page++) {
                    const data = await request('series', {
                        metricId: selectedMetric,
                        resolution: selectedResolution,
                        start: range.start,
                        end: range.end,
                        limit: 5000,
                        after
                    });

                    if (requestId !== generation) return;

                    if (!metadata) metadata = data;

                    points.push(...data.points);

                    if (points.length > 20000) {
                        throw new Error(
                            'Too many graph points. Choose hourly or daily ' +
                            'resolution, or a shorter date range.'
                        );
                    }

                    if (data.nextAfter === null) break;

                    if (data.nextAfter <= after || page === 19) {
                        throw new Error('Historical pagination limit reached.');
                    }

                    after = data.nextAfter;

                    status.textContent =
                        'Retrieved ' + points.length + ' points...';
                }

                if (requestId !== generation) return;

                current = {
                    ...metadata,
                    points
                };

                render();

                status.textContent =
                    points.length + ' historical points loaded.';

            } catch (error) {
                if (requestId === generation) {
                    status.textContent = error.message;
                }
            } finally {
                busy = false;
                load.disabled = !metrics.size;
                refreshMetrics.disabled = false;
            }
        }

        preset.addEventListener('change', () => {
            applyPreset();
            invalidate();
        });

        for (const input of [from, to]) {
            input.addEventListener('change', () => {
                preset.value = 'custom';
                invalidate();
            });
        }

        metric.addEventListener('change', () => {
            updateDisplay();
            invalidate();
        });

        resolution.addEventListener('change', () => {
            updateDisplay();
            invalidate();
        });

        display.addEventListener('change', render);

        get('export').addEventListener('click', () => {
            if (!current || results.hidden || busy) return;

            try {
                const exporter = window.VSMHistoryExport;

                exporter.download(
                    exporter.history(current),
                    exporter.filename([
                        'victron-history',
                        current.metric.id,
                        current.metric.label,
                        current.resolution,
                        new Date(current.start * 1000)
                            .toISOString().slice(0, 10),
                        new Date((current.end - 1) * 1000)
                            .toISOString().slice(0, 10)
                    ])
                );
            } catch (error) {
                status.textContent = 'Unable to export readings.';
            }
        });

        form.addEventListener('submit', loadHistory);

        refreshMetrics.addEventListener('click', () => {
            invalidate();
            loadMetrics();
        });

        applyPreset();
        loadMetrics();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
