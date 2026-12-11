<?php

declare(strict_types=1);

namespace OCA\VictronSolarMonitor\Service;

final class JsonDiscovery {

    private const MAX_FIELDS = 100;
    private const MAX_DEPTH = 10;

    public static function fields(string $payload): array {

        if (
            strlen($payload) > 2048 ||
            !mb_check_encoding($payload, 'UTF-8')
        ) {
            return [];
        }

        try {
            $decoded = json_decode(
                $payload,
                false,
                512,
                JSON_THROW_ON_ERROR
            );
        } catch (\JsonException $e) {
            return [];
        }

        if (!is_object($decoded) && !is_array($decoded)) {
            return [];
        }

        $fields = [];

        self::walk($decoded, '', 0, $fields);

        return $fields;
    }

    private static function walk(
        mixed $value,
        string $path,
        int $depth,
        array &$fields
    ): void {

        if (
            $depth > self::MAX_DEPTH ||
            count($fields) >= self::MAX_FIELDS
        ) {
            return;
        }

        if (is_object($value) || is_array($value)) {

            foreach ($value as $key => $child) {

                if (count($fields) >= self::MAX_FIELDS) {
                    break;
                }

                $segment = str_replace(
                    ['~', '/'],
                    ['~0', '~1'],
                    (string) $key
                );

                self::walk(
                    $child,
                    $path . '/' . $segment,
                    $depth + 1,
                    $fields
                );
            }

            return;
        }

        if (!MeasurementIdentity::validPath($path)) {
            return;
        }

        $numeric = is_int($value) ||
            is_float($value) ||
            (is_string($value) && is_numeric($value));

        $fields[] = [
            'jsonPath' => $path,
            'format' => $numeric || $value === null
                ? 'json_value'
                : 'json_text',
        ];
    }
}
