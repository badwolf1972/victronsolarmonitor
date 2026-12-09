<?php

declare(strict_types=1);

namespace OCA\VictronSolarMonitor\Service;

class MeasurementConverter {

    public function convert(
        string $payload,
        array $measurement,
        string $profile = 'generic'
    ): array {

        $format = $measurement['format'] ?? 'numeric';
        $unit = $measurement['unit'] ?? '';
        $scale = $measurement['scale'] ?? 1;

        if (strlen($payload) > 2048) {
            return $this->invalid('Payload too large');
        }

        if (!mb_check_encoding($payload, 'UTF-8')) {
            return $this->invalid('Invalid UTF-8');
        }

        $value = $payload;

        if (in_array($format, ['json_value', 'json_text'], true)) {
            try {
                $decoded = json_decode(
                    $payload,
                    true,
                    512,
                    JSON_THROW_ON_ERROR
                );

                if (
                    !is_array($decoded) ||
                    !array_key_exists('value', $decoded)
                ) {
                    return $this->invalid('Missing JSON value');
                }

                $value = $decoded['value'];

            } catch (\JsonException $e) {
                return $this->invalid('Invalid JSON');
            }
        }

        if ($value === null) {
            return $this->invalid('Unavailable');
        }

        if (is_array($value) || is_object($value)) {
            return $this->invalid('Invalid value');
        }

        if (
            is_string($value) &&
            (
                trim($value) === '' ||
                preg_match(
                    '/^(null|undefined|unknown|unavailable|nan|n\/a|---)$/i',
                    trim($value)
                )
            )
        ) {
            return $this->invalid('Unavailable');
        }

        if (in_array($format, ['text', 'json_text'], true)) {

            if (is_bool($value)) {
                $value = $value ? 'true' : 'false';
            }

            return [
                'valid' => true,
                'value' => (string) $value,
                'type' => 'text',
                'unit' => '',
                'error' => null,
            ];
        }

        if (!in_array($format, ['numeric', 'json_value'], true)) {
            return $this->invalid('Unsupported payload format');
        }

        if (!$this->isNumeric($value)) {
            return $this->invalid('Not numeric');
        }

        if (!$this->isNumeric($scale)) {
            return $this->invalid('Invalid multiplier');
        }

        $topic = $measurement['topic'] ?? '';
        $parts = explode('/', $topic);
        $key = strtolower((string) end($parts));

        $veDirect = in_array(
            $profile,
            ['vedirect_raw', 'vedirect_converted'],
            true
        );

        if (
            $veDirect &&
            $key === 'ttg' &&
            (float) $value === -1.0
        ) {
            return $this->invalid('Unavailable');
        }

        $result = (float) $value * (float) $scale;

        if (!is_finite($result)) {
            return $this->invalid('Invalid numeric result');
        }

        if (
            $key === 'soc' &&
            $unit === '%' &&
            ($result < 0 || $result > 100)
        ) {
            return $this->invalid('Invalid SOC');
        }

        return [
            'valid' => true,
            'value' => $result,
            'type' => 'numeric',
            'unit' => $unit,
            'error' => null,
        ];
    }

    private function isNumeric(mixed $value): bool {

        if (is_int($value) || is_float($value)) {
            return is_finite((float) $value);
        }

        if (!is_string($value)) {
            return false;
        }

        return preg_match(
            '/^[+-]?(?:\d+(?:\.\d*)?|\.\d+)(?:e[+-]?\d+)?$/i',
            trim($value)
        ) === 1 && is_finite((float) $value);
    }

    private function invalid(string $reason): array {
        return [
            'valid' => false,
            'value' => null,
            'type' => null,
            'unit' => '',
            'error' => $reason,
        ];
    }
}
