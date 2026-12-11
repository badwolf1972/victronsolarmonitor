<?php

declare(strict_types=1);

namespace OCA\VictronSolarMonitor\Service;

final class HistoricalAggregator {

    public const MAX_COUNTER_GAP = 1800;

    public static function summarise(
        array $samples,
        string $kind = 'gauge',
        ?array $previous = null,
        int $maxGap = self::MAX_COUNTER_GAP
    ): ?array {

        if ($maxGap <= 0) {

            throw new \InvalidArgumentException(
                'Invalid maximum counter gap.'
            );
        }

        if ($samples === []) {
            return null;
        }

        usort(
            $samples,
            static fn(array $a, array $b): int =>
                $a['recorded_at'] <=> $b['recorded_at']
        );

        $first = $samples[0];

        $last = $samples[count($samples) - 1];

        $summary = [
            'sample_count' => 0,
            'min_value' => (float) $first['numeric_value'],
            'max_value' => (float) $first['numeric_value'],
            'sum_value' => 0.0,
            'first_value' => (float) $first['numeric_value'],
            'last_value' => (float) $last['numeric_value'],
            'first_at' => (int) $first['recorded_at'],
            'last_at' => (int) $last['recorded_at'],
            'counter_delta' => $kind === 'counter'
                ? 0.0
                : null,
            'reset_count' => 0,
            'gap_count' => 0,
            'covered_seconds' => 0,
            'transition_count' => 0,
            'unallocated_delta' => $kind === 'counter'
                ? 0.0
                : null,
        ];

        $previousValue = null;
        $previousTime = null;

        if (
            $previous !== null &&
            $previous['recorded_at'] < $first['recorded_at']
        ) {

            $previousValue = (float) $previous['numeric_value'];
            $previousTime = (int) $previous['recorded_at'];

            if (!is_finite($previousValue)) {

                throw new \InvalidArgumentException(
                    'Non-finite previous historical sample.'
                );
            }
        }

        foreach ($samples as $sample) {

            $value = (float) $sample['numeric_value'];

            if (!is_finite($value)) {

                throw new \InvalidArgumentException(
                    'Non-finite historical sample.'
                );
            }

            $summary['sample_count']++;

            $summary['sum_value'] += $value;

            $summary['min_value'] = min(
                $summary['min_value'],
                $value
            );

            $summary['max_value'] = max(
                $summary['max_value'],
                $value
            );

            if (
                $kind === 'counter' &&
                $previousValue !== null
            ) {

                $elapsed =
                    (int) $sample['recorded_at'] - $previousTime;

                if ($elapsed <= 0) {

                    throw new \InvalidArgumentException(
                        'Duplicate historical counter timestamp.'
                    );
                }

                if ($elapsed > $maxGap) {

                    $summary['gap_count']++;

                    if ($value >= $previousValue) {

                        $summary['unallocated_delta'] +=
                            $value - $previousValue;
                    }
                }

                if ($value < $previousValue) {

                    $summary['reset_count']++;

                } elseif ($elapsed <= $maxGap) {

                    $summary['counter_delta'] +=
                        $value - $previousValue;

                    $summary['transition_count']++;

                    $summary['covered_seconds'] += $elapsed;
                }
            }

            $previousValue = $value;
            $previousTime = (int) $sample['recorded_at'];
        }

        return $summary;
    }

    public static function merge(
        array $summaries,
        string $kind = 'gauge'
    ): ?array {

        $summaries = array_values(array_filter(
            $summaries,
            static fn(array $summary): bool =>
                (int) $summary['sample_count'] > 0
        ));

        if ($summaries === []) {
            return null;
        }

        usort(
            $summaries,
            static fn(array $a, array $b): int =>
                $a['first_at'] <=> $b['first_at']
        );

        $first = $summaries[0];

        $merged = [
            'sample_count' => 0,
            'min_value' => (float) $first['min_value'],
            'max_value' => (float) $first['max_value'],
            'sum_value' => 0.0,
            'first_value' => (float) $first['first_value'],
            'last_value' => (float) $first['last_value'],
            'first_at' => (int) $first['first_at'],
            'last_at' => (int) $first['last_at'],
            'counter_delta' => $kind === 'counter'
                ? 0.0
                : null,
            'reset_count' => 0,
            'gap_count' => 0,
            'covered_seconds' => 0,
            'transition_count' => 0,
            'unallocated_delta' => $kind === 'counter'
                ? 0.0
                : null,
        ];

        $previousEnd = null;

        foreach ($summaries as $summary) {

            if (
                $previousEnd !== null &&
                (int) $summary['first_at'] <= $previousEnd
            ) {
                throw new \InvalidArgumentException(
                    'Overlapping historical summaries.'
                );
            }

            $merged['sample_count'] +=
                (int) $summary['sample_count'];

            $merged['sum_value'] +=
                (float) $summary['sum_value'];

            $merged['min_value'] = min(
                $merged['min_value'],
                (float) $summary['min_value']
            );

            $merged['max_value'] = max(
                $merged['max_value'],
                (float) $summary['max_value']
            );

            $merged['last_value'] =
                (float) $summary['last_value'];

            $merged['last_at'] =
                (int) $summary['last_at'];

            $merged['reset_count'] +=
                (int) $summary['reset_count'];

            foreach ([
                'gap_count',
                'covered_seconds',
                'transition_count',
            ] as $column) {

                $merged[$column] +=
                    (int) $summary[$column];
            }

            if ($kind === 'counter') {

                $merged['unallocated_delta'] +=
                    (float) $summary['unallocated_delta'];
            }

            if ($kind === 'counter') {

                if ($summary['counter_delta'] === null) {
                    throw new \InvalidArgumentException(
                        'Missing historical counter delta.'
                    );
                }

                $merged['counter_delta'] +=
                    (float) $summary['counter_delta'];
            }

            $previousEnd = (int) $summary['last_at'];
        }

        return $merged;
    }

    public static function average(array $summary): ?float {

        $count = (int) $summary['sample_count'];

        if ($count <= 0) {
            return null;
        }

        return (float) $summary['sum_value'] / $count;
    }
}
