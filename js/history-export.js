(function (root) {
    'use strict';

    function cell(value) {
        if (value === null || value === undefined) {
            return '';
        }

        if (typeof value === 'number') {
            return Number.isFinite(value) ? String(value) : '';
        }

        if (typeof value === 'boolean') {
            return value ? 'true' : 'false';
        }

        let text = String(value);

        // Protect spreadsheet users against formula injection.
        if (/^[\s\uFEFF]*[=+\-@]/u.test(text) ||
            /^[\t\r\n]/.test(text)) {
            text = "'" + text;
        }

        return '"' + text.replace(/"/g, '""') + '"';
    }

    function csv(rows) {
        return rows.map(row =>
            row.map(cell).join(',')
        ).join('\r\n') + '\r\n';
    }

    function timestamp(value) {
        return value === null || value === undefined
            ? ''
            : new Date(value * 1000).toISOString();
    }

    function history(data) {
        const metric = data.metric;

        const common = [
            'Metric ID',
            'Device',
            'Measurement',
            'Unit',
            'Metric kind',
            'Resolution',
            'Timestamp UTC'
        ];

        const raw = data.resolution === 'raw';

        const columns = raw
            ? ['Value']
            : [
                'Sample count',
                'Minimum',
                'Maximum',
                'Average',
                'Sum',
                'First value',
                'Last value',
                'First reading UTC',
                'Last reading UTC',
                'Counter delta',
                'Counter resets',
                'Data gaps',
                'Covered seconds',
                'Accepted transitions',
                'Unallocated delta'
            ];

        const rows = [[...common, ...columns]];

        for (const point of data.points) {
            const prefix = [
                metric.id,
                metric.device,
                metric.label,
                metric.unit,
                metric.metric_kind,
                data.resolution,
                timestamp(point.timestamp)
            ];

            const values = raw
                ? [point.value]
                : [
                    point.count,
                    point.min,
                    point.max,
                    point.average,
                    point.sum,
                    point.first,
                    point.last,
                    timestamp(point.firstAt),
                    timestamp(point.lastAt),
                    point.counterDelta,
                    point.resetCount,
                    point.gapCount,
                    point.coveredSeconds,
                    point.transitionCount,
                    point.unallocatedDelta
                ];

            rows.push([...prefix, ...values]);
        }

        return csv(rows);
    }

    function report(current, baseline, metric) {
        const rows = [[
            'Metric ID',
            'Device',
            'Measurement',
            'Unit',
            'Metric kind',
            'Year',
            'Period',
            'Start UTC',
            'End UTC exclusive',
            'Calendar days',
            'Elapsed days',
            'Processed days',
            'Recorded days',
            'Missing days',
            'Pending days',
            'Counter days',
            'Sample count',
            'Minimum',
            'Maximum',
            'Average',
            'Recorded counter change',
            'Accepted transitions',
            'Counter resets',
            'Data gaps',
            'Unallocated change',
            'Covered seconds',
            'Period ended',
            'All calendar days recorded'
        ]];

        for (const annual of [current, baseline]) {
            const periods = [
                {label: 'Annual', data: annual},
                ...annual.months.map(month => ({
                    label: String(month.month).padStart(2, '0'),
                    data: month
                }))
            ];

            for (const period of periods) {
                const data = period.data;

                rows.push([
                    metric.id,
                    metric.device,
                    metric.label,
                    metric.unit,
                    metric.metric_kind,
                    annual.year,
                    period.label,
                    timestamp(data.start),
                    timestamp(data.end),
                    data.calendarDays,
                    data.elapsedDays,
                    data.processedDays,
                    data.recordedDays,
                    data.missingDays,
                    data.pendingDays,
                    data.counterDays,
                    data.samples,
                    data.minimum,
                    data.maximum,
                    data.average,
                    data.counterDelta,
                    data.transitions,
                    data.resets,
                    data.gaps,
                    data.unallocated,
                    data.coveredSeconds,
                    data.periodEnded,
                    data.allDaysRecorded
                ]);
            }
        }

        return csv(rows);
    }

    function filename(parts) {
        return parts.map(part =>
            String(part)
                .replace(/[^a-zA-Z0-9_-]+/g, '-')
                .replace(/^-+|-+$/g, '')
        ).filter(Boolean).join('-').slice(0, 180) + '.csv';
    }

    function download(content, name) {
        const blob = new Blob(
            ['\uFEFF', content],
            {type: 'text/csv;charset=utf-8'}
        );

        const url = URL.createObjectURL(blob);
        const link = document.createElement('a');

        link.href = url;
        link.download = name;
        link.hidden = true;

        document.body.appendChild(link);

        try {
            link.click();
        } finally {
            link.remove();

            setTimeout(() => {
                URL.revokeObjectURL(url);
            }, 30000);
        }
    }

    const api = {
        cell,
        csv,
        timestamp,
        history,
        report,
        filename,
        download
    };

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = api;
    } else {
        root.VSMHistoryExport = api;
    }
})(typeof window !== 'undefined' ? window : globalThis);
