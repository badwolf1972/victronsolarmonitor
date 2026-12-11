(function (root) {
    'use strict';

    function finite(value) {
        return typeof value === 'number' &&
            Number.isFinite(value);
    }

    function statistics(points, resolution) {
        let count = 0;
        let sum = 0;
        let minimum = Infinity;
        let maximum = -Infinity;
        let counterDelta = 0;
        let transitions = 0;
        let resets = 0;
        let gaps = 0;
        let unallocated = 0;
        let coveredSeconds = 0;

        for (const point of points) {
            if (resolution === 'raw') {
                if (!finite(point.value)) continue;

                count++;
                sum += point.value;
                minimum = Math.min(minimum, point.value);
                maximum = Math.max(maximum, point.value);
                continue;
            }

            if (point.count > 0 && finite(point.sum)) {
                count += point.count;
                sum += point.sum;
                minimum = Math.min(minimum, point.min);
                maximum = Math.max(maximum, point.max);
            }

            if (finite(point.counterDelta)) {
                counterDelta += point.counterDelta;
            }

            transitions += point.transitionCount || 0;
            resets += point.resetCount || 0;
            gaps += point.gapCount || 0;
            unallocated += point.unallocatedDelta || 0;
            coveredSeconds += point.coveredSeconds || 0;
        }

        return {
            count,
            minimum: count ? minimum : null,
            maximum: count ? maximum : null,
            average: count ? sum / count : null,
            counterDelta: transitions ? counterDelta : null,
            transitions,
            resets,
            gaps,
            unallocated,
            coveredSeconds
        };
    }

    function series(points, resolution, display) {
        const definitions = resolution === 'raw'
            ? [['value', 'Reading']]
            : display === 'range'
                ? [['min', 'Minimum'], ['max', 'Maximum']]
                : [[display, {
                    average: 'Average',
                    last: 'Last reading',
                    counterDelta: 'Counter change'
                }[display] || 'Reading']];

        return definitions.map(([key, label]) => ({
            label,
            points: points.map(point => ({
                timestamp: point.timestamp,
                value: finite(point[key]) ? point[key] : null
            }))
        }));
    }

    function segments(points, maximumGap) {
        const output = [];
        let current = [];

        for (const point of points) {
            const previous = current[current.length - 1];

            if (
                !finite(point.value) ||
                (previous &&
                    point.timestamp - previous.timestamp > maximumGap)
            ) {
                if (current.length) output.push(current);
                current = [];
            }

            if (finite(point.value)) current.push(point);
        }

        if (current.length) output.push(current);

        return output;
    }

    function bounds(series) {
        let minimum = Infinity;
        let maximum = -Infinity;

        for (const line of series) {
            for (const point of line.points) {
                if (!finite(point.value)) continue;
                minimum = Math.min(minimum, point.value);
                maximum = Math.max(maximum, point.value);
            }
        }

        if (!finite(minimum)) return null;

        const padding = minimum === maximum
            ? Math.max(Math.abs(minimum) * 0.05, 0.01)
            : (maximum - minimum) * 0.05;

        return {
            minimum: minimum - padding,
            maximum: maximum + padding
        };
    }

    function dateRange(from, to) {
        const start = Date.parse(from + 'T00:00:00Z') / 1000;
        const end = Date.parse(to + 'T00:00:00Z') / 1000 + 86400;

        if (!Number.isFinite(start) ||
            !Number.isFinite(end) ||
            start < 1 ||
            end <= start) {
            throw new Error('Select a valid date range.');
        }

        return {start, end};
    }

    const api = {
        statistics,
        series,
        segments,
        bounds,
        dateRange
    };

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = api;
    } else {
        root.VSMHistoryChart = api;
    }
})(typeof window !== 'undefined' ? window : globalThis);
