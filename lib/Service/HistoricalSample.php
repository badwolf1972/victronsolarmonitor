<?php

declare(strict_types=1);

namespace OCA\VictronSolarMonitor\Service;

final class HistoricalSample {

    public static function prepare(
        array $reading,
        string $sourceId,
        array $settings
    ): ?array {

        if (($settings['enabled'] ?? false) !== true) {
            return null;
        }

        if (($reading['valid'] ?? false) !== true) {
            return null;
        }

        if (($reading['type'] ?? null) !== 'numeric') {
            return null;
        }

        if (
            !empty($reading['retained']) &&
            empty($settings['includeRetained'])
        ) {
            return null;
        }

        $value = $reading['value'] ?? null;

        if (!is_int($value) && !is_float($value)) {
            return null;
        }

        $value = (float) $value;

        if (!is_finite($value)) {
            return null;
        }

        $timestamp = $reading['receivedAt'] ?? null;

        if (!is_int($timestamp) || $timestamp <= 0) {
            return null;
        }

        $interval = $settings['interval'] ?? 60;

        if (!is_int($interval) || $interval <= 0) {
            return null;
        }

        $bucket = intdiv(
            $timestamp,
            $interval
        ) * $interval;

        return [
            'identity' => HistoricalIdentity::key(
                $reading,
                $sourceId
            ),
            'source_id' => $sourceId,
            'device' => $reading['device'],
            'topic' => $reading['topic'],
            'json_path' => $reading['jsonPath'] ?? '',
            'label' => $reading['label'],
            'unit' => $reading['unit'] ?? '',
            'profile' => $reading['profile'] ?? 'generic',
            'format' => $reading['format'] ?? 'numeric',
            'scale' => (float) ($reading['scale'] ?? 1),
            'metric_kind' => HistoricalMetricKind::classify($reading),
            'bucket_start' => $bucket,
            'recorded_at' => $timestamp,
            'numeric_value' => $value,
        ];
    }
}
