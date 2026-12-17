<?php

namespace Workflow\Tools;

class DataStorage extends Calculator
{
    protected const SECTION = 'datastorage';

    private const DECIMAL = ['B', 'kB', 'MB', 'GB', 'TB', 'PB', 'EB', 'ZB', 'YB'];
    private const BINARY = ['B', 'KiB', 'MiB', 'GiB', 'TiB', 'PiB', 'EiB', 'ZiB', 'YiB'];

    public static function isSymbol(string $name): bool
    {
        static $symbols = null;
        $symbols ??= array_change_key_case(array_flip(['bit', ...self::DECIMAL, ...self::BINARY]));
        return isset($symbols[$name]);
    }

    public function processQuery(): array
    {
        $input = $this->workflow->amount($this->query);
        if (!$input) {
            return [];
        }
        [$amount, $text, $literal] = $input;
        $units = $this->sizeTypes();
        $aliases = $this->aliases();
        $pair = $this->pair($text, static fn($name) => $units[$aliases[$name] ?? $name] ?? null);
        if (!$pair) {
            return [];
        }
        [$source, $target] = $pair;
        $ratio = $source['bytes'] / $target['bytes'];
        $converted = $amount * $ratio;
        if (abs($converted) >= 1e14 && function_exists('bcmul')) {
            $converted = $this->largeSize($literal, $source['bytes'], $target['bytes']);
        } elseif ($ratio >= 1e15 && preg_match('/^[+-]?[1-9]\d*$/D', $literal) && log10($ratio) == round(log10($ratio))) {
            $converted = ltrim($literal, '+') . str_repeat('0', (int) round(log10($ratio)));
        }
        $value = $this->workflow->formatNumber($converted);
        return [$this->numberItem($value, $value . ' ' . $target['unit'])];
    }

    /** Keep all significant digits of large byte and bit counts without casting to a machine integer. */
    private function largeSize(string $amount, string $source, string $target): string
    {
        $digits = max(0, min(16, (int) $this->workflow->getSetting('decimals', 8)));
        $bytes = bcmul($amount, $source, strlen($amount) + 3);
        $result = bcdiv($bytes, $target, $digits + 1);
        $half = ($result[0] === '-' ? '-' : '') . '0.' . str_repeat('0', $digits) . '5';
        return bcadd($result, $half, $digits);
    }

    public function sizeTypes(): array
    {
        $units = ['bit' => ['unit' => 'bit', 'bytes' => '0.125']];
        $binary = $this->workflow->getSetting('datastorage_force_binary');
        foreach (self::DECIMAL as $exponent => $label) {
            $bytes = $binary ? sprintf('%.0f', 1024 ** $exponent) : '1' . str_repeat('000', $exponent);
            $units[strtolower($label)] = ['unit' => $label, 'bytes' => $bytes];
        }
        foreach (self::BINARY as $exponent => $label) {
            $units[strtolower($label)] = ['unit' => $label, 'bytes' => sprintf('%.0f', 1024 ** $exponent)];
        }
        return $units;
    }
}
