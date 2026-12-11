<?php

declare(strict_types=1);

namespace OCA\VictronSolarMonitor\Service;

final class MeasurementIdentity {

    public static function path(array $measurement): string {
        $format = $measurement['format'] ?? 'numeric';

        if (!in_array($format, ['json_value', 'json_text'], true)) {
            return '';
        }

        return $measurement['jsonPath'] ?? '/value';
    }

    public static function validPath(string $path): bool {
        return strlen($path) <= 512 &&
            mb_check_encoding($path, 'UTF-8') &&
            str_starts_with($path, '/') &&
            !preg_match('/[\x00-\x1F]/', $path) &&
            !preg_match('/~(?![01])/', $path);
    }

    public static function key(
        string $device,
        string $topic,
        string $path = ''
    ): string {
        return hash(
            'sha256',
            $device . "\0" . $topic .
                ($path === '' ? '' : "\0" . $path)
        );
    }

    public static function extract(
        mixed $decoded,
        string $path
    ): mixed {

        if (!self::validPath($path)) {
            throw new \InvalidArgumentException(
                'Invalid JSON extraction path'
            );
        }

        $segments = explode('/', substr($path, 1));

        foreach ($segments as $segment) {

            $segment = str_replace(
                ['~1', '~0'],
                ['/', '~'],
                $segment
            );

            if (is_object($decoded) &&
                property_exists($decoded, $segment)) {
                $decoded = $decoded->{$segment};
                continue;
            }

            if (is_array($decoded) &&
                preg_match('/^(0|[1-9][0-9]*)$/D', $segment) &&
                array_key_exists($segment, $decoded)) {
                $decoded = $decoded[$segment];
                continue;
            }

            throw new \OutOfBoundsException(
                'Missing JSON value'
            );
        }

        return $decoded;
    }
}
