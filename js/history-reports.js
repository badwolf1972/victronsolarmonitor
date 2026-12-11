(function (root) {
    'use strict';

    function yearRange(year) {
        if (!Number.isInteger(year) || year < 1971 || year > 9998) {
            throw new Error('Invalid reporting year.');
        }

        return {
            start: Date.UTC(year, 0, 1) / 1000,
            end: Date.UTC(year + 1, 0, 1) / 1000
        };
    }

    function monthRange(year, month) {
        yearRange(year);

        if (!Number.isInteger(month) || month < 1 || month > 12) {
            throw new Error('Invalid reporting month.');
        }

        return {
            start: Date.UTC(year, month - 1, 1) / 1000,
            end: Date.UTC(year, month, 1) / 1000
        };
    }

    function summarise(points, start, end, kind, now, completeBefore) {
        if (end <= start) {
            throw new Error('Invalid reporting period.');
        }

        const counter = kind === 'counter';

        let samples = 0;
        let sum = 0;
        let minimum = Infinity;
        let maximum = -Infinity;
        let delta = 0;
        let transitions = 0;
        let resets = 0;
        let gaps = 0;
        let unallocated = 0;
        let coveredSeconds = 0;

        const days = new Set();
        const counterDays = new Set();

        for (const point of points) {
            if (point.timestamp < start ||
                point.timestamp >= end) {
                continue;
            }

            if (days.has(point.timestamp)) {
                throw new Error('Duplicate daily summary.');
            }

            if (point.timestamp % 86400 !== 0) {
                throw new Error('Unaligned daily summary.');
            }

            if (point.count <= 0) continue;

            days.add(point.timestamp);

            samples += point.count;
            sum += point.sum;
            minimum = Math.min(minimum, point.min);
            maximum = Math.max(maximum, point.max);

            if (counter) {
                if (Number.isFinite(point.counterDelta) &&
                    point.transitionCount > 0) {
                    delta += point.counterDelta;
                    transitions += point.transitionCount;
                    counterDays.add(point.timestamp);
                }

                resets += point.resetCount || 0;
                gaps += point.gapCount || 0;
                unallocated += point.unallocatedDelta || 0;
                coveredSeconds += point.coveredSeconds || 0;
            }
        }

        const calendarDays = (end - start) / 86400;

        const elapsedEnd = Math.min(
            end,
            Math.floor(now / 86400) * 86400
        );

        const elapsedDays = Math.max(
            0,
            (elapsedEnd - start) / 86400
        );

        const processedEnd = completeBefore === null
            ? start
            : Math.min(elapsedEnd, completeBefore);

        const processedDays = Math.max(
            0,
            Math.floor((processedEnd - start) / 86400)
        );

        return {
            start,
            end,
            calendarDays,
            elapsedDays,
            processedDays,
            recordedDays: days.size,
            counterDays: counterDays.size,
            missingDays: Math.max(0, processedDays - days.size),
            pendingDays: Math.max(0, elapsedDays - processedDays),
            samples,
            minimum: samples ? minimum : null,
            maximum: samples ? maximum : null,
            average: samples ? sum / samples : null,
            counterDelta: counter && transitions ? delta : null,
            transitions,
            resets,
            gaps,
            unallocated: counter ? unallocated : null,
            coveredSeconds,
            periodEnded: now >= end,
            allDaysRecorded:
                now >= end &&
                processedDays === calendarDays &&
                days.size === calendarDays
        };
    }

    function annual(points, year, kind, now, completeBefore) {
        const range = yearRange(year);

        const months = [];

        for (let month = 1; month <= 12; month++) {
            const period = monthRange(year, month);

            months.push({
                month,
                ...summarise(
                    points,
                    period.start,
                    period.end,
                    kind,
                    now,
                    completeBefore
                )
            });
        }

        return {
            year,
            months,
            ...summarise(
                points,
                range.start,
                range.end,
                kind,
                now,
                completeBefore
            )
        };
    }

    function difference(current, previous) {
        if (!Number.isFinite(current) ||
            !Number.isFinite(previous)) {
            return {
                absolute: null,
                percent: null
            };
        }

        return {
            absolute: current - previous,
            percent: previous === 0
                ? null
                : (current - previous) /
                    Math.abs(previous) * 100
        };
    }

    function compare(current, previous, kind) {
        const key = kind === 'counter'
            ? 'counterDelta'
            : 'average';

        const comparable =
            current.allDaysRecorded &&
            previous.allDaysRecorded &&
            (kind !== 'counter' || (
                current.counterDays === current.calendarDays &&
                previous.counterDays === previous.calendarDays &&
                current.resets === 0 &&
                previous.resets === 0 &&
                current.gaps === 0 &&
                previous.gaps === 0
            ));

        return {
            current: current[key],
            previous: previous[key],
            comparable,
            ...(
                comparable
                    ? difference(current[key], previous[key])
                    : {absolute: null, percent: null}
            )
        };
    }

    const api = {
        yearRange,
        monthRange,
        summarise,
        annual,
        difference,
        compare
    };

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = api;
    } else {
        root.VSMHistoryReports = api;
    }
})(typeof window !== 'undefined' ? window : globalThis);
