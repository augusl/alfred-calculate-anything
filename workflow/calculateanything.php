<?php

namespace Workflow;

use OverflowException;
use Workflow\Tools\CalculatorInterface;
use Workflow\Tools\Color;
use Workflow\Tools\Cryptocurrency;
use Workflow\Tools\Currency;
use Workflow\Tools\DataStorage;
use Workflow\Tools\Percentage;
use Workflow\Tools\PXEmRem;
use Workflow\Tools\Time;
use Workflow\Tools\Units;
use Workflow\Tools\Vat;

class CalculateAnything
{
    private const TOOLS = [
        'percentage' => Percentage::class,
        'pxemrem' => PXEmRem::class,
        'vat' => Vat::class,
        'datastorage' => DataStorage::class,
        'units' => Units::class,
        'currency' => Currency::class,
        'cryptocurrency' => Cryptocurrency::class,
        'time' => Time::class,
        'color' => Color::class,
    ];

    // Keep legacy environment names usable alongside Alfred's configuration panel.
    private const OPTIONS = [
        'time_zone' => 'timezone',
        'time_format' => 'date_format',
        'base_currency' => 'base_currencies',
        'fixer_apikey' => 'apikey_fixer',
        'coinmarket_apikey' => 'apikey_coinmarket',
        'vat_percentage' => 'vat_value',
        'base_pixels' => 'pixels_base',
    ];

    private string $query;
    private array $translations;
    private array $keywords;
    private array $settings = [];

    public function __construct(string $query = '')
    {
        $this->query = \Alfred\cleanQuery($query);
        $this->translations = \Alfred\getTranslation();
        $this->settings['language'] = $this->translations['code'];
        $this->keywords = $this->loadKeywords($this->translations['code']);
    }

    private function loadKeywords(string $language): array
    {
        $keywords = \Alfred\loadTranslationsFile('en_EN-keys');
        if ($language === 'en_EN') {
            return $keywords;
        }
        foreach (\Alfred\loadTranslationsFile($language . '-keys') as $section => $aliases) {
            foreach ($aliases as $name => $value) {
                if (is_array($value)) {
                    $value = array_unique(array_merge($value, $keywords[$section][$name] ?? []));
                }
                $keywords[$section][$name] = $value;
            }
        }
        return $keywords;
    }

    public function getSetting(string $name, mixed $default = null): mixed
    {
        if (!array_key_exists($name, $this->settings)) {
            $value = \Alfred\getVariable($name);
            if (isset(self::OPTIONS[$name])) {
                $panel = \Alfred\getVariable(self::OPTIONS[$name]);
                if ($panel !== null && $panel !== 'none' && !($name === 'time_format' && $value && $panel === 'j F, Y, g:i:s a')) {
                    $value = $panel;
                }
            }
            $this->settings[$name] = $value;
        }
        return $this->settings[$name] ?? $default;
    }

    public function getTranslation(string $key = ''): array
    {
        return $key === '' ? $this->translations : ($this->translations[$key] ?? []);
    }

    public function getKeywords(string $section): array
    {
        return $this->keywords[$section] ?? [];
    }

    public function getText(string $key): string
    {
        return $this->translations['general'][$key] ?? '';
    }

    public function getCalculator(string $id, ?string $query = null): ?CalculatorInterface
    {
        $class = self::TOOLS[$id] ?? null;
        return $class ? new $class($this, $query === null ? $this->query : \Alfred\cleanQuery($query)) : null;
    }

    /** The two providers return different errors. Never echo API keys or upstream response bodies. */
    public function doRequest(string $url, array $headers = []): array
    {
        if (!function_exists('curl_init')) {
            return [];
        }
        $curl = curl_init($url);
        if ($curl === false || !curl_setopt_array($curl, [
            CURLOPT_HTTPHEADER => array_merge(['Accept: application/json'], $headers),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 8,
            CURLOPT_ENCODING => '',
        ])) {
            return [];
        }
        $body = curl_exec($curl);
        $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        if ($status === 429) {
            return ['status' => ['error_code' => 429]];
        }
        if (!is_string($body) || $status !== 200) {
            return [];
        }
        $response = json_decode($body, true);
        return is_array($response) ? $response : [];
    }

    public function processQuery(): array
    {
        if (!preg_match('/^[+-]?(?:\d|[.,]\d)/', $this->query) || strlen($this->query) > 512) {
            return [];
        }
        // Only load the coin catalogue if the inexpensive local converters did not match.
        foreach (['percentage', 'pxemrem', 'vat', 'datastorage', 'units', 'currency'] as $name) {
            $items = $this->getCalculator($name)->processQuery();
            if ($items) {
                return $items;
            }
        }
        return [];
    }

    public function processVat(): array
    {
        return (new Vat($this, $this->query))->keywordQuery();
    }

    public function processTime(): array
    {
        return $this->getCalculator('time')->processQuery();
    }

    public function processColor(): array
    {
        return $this->getCalculator('color')->processQuery();
    }

    /** Only accept thousands separators in groups of three. */
    public function numberPattern(): string
    {
        return $this->getSetting('decimal_separator') === 'comma'
            ? '[+-]?(?:(?:\d{1,3}(?:[. ]\d{3})+|\d+)(?:,\d+)?|,\d+)'
            : '[+-]?(?:(?:\d{1,3}(?:[, ]\d{3})+|\d+)(?:\.\d+)?|\.\d+)';
    }

    public function cleanupNumber(string $value): float
    {
        return (float) $this->numberLiteral($value);
    }

    private function numberLiteral(string $value): string
    {
        return $this->getSetting('decimal_separator') === 'comma'
            ? str_replace([' ', '.', ','], ['', '', '.'], $value)
            : str_replace([' ', ','], '', $value);
    }

    /** @return array{float, string, string}|null Parsed amount, remaining text and exact decimal input. */
    public function amount(string $query): ?array
    {
        // A space can separate the amount from a ticker starting with a digit (e.g. 1 1INCH).
        if (!preg_match('~^(' . $this->numberPattern() . ') ?((?:[^\d.,\s]|(?<= )\d).*)$~uD', $query, $match)) {
            return null;
        }
        $literal = $this->numberLiteral($match[1]);
        $amount = (float) $literal;
        return is_finite($amount) ? [$amount, $match[2], $literal] : null;
    }

    private function separators(): array
    {
        return match ($this->getSetting('number_output_format')) {
            'dot_comma' => [',', '.'],
            'space_comma' => [',', ' '],
            default => ['.', ','],
        };
    }

    /** Clipboard parsing depends on the output format, independently of the input locale. */
    public function plainNumber(string $formatted): string
    {
        [$point, $group] = $this->separators();
        return str_replace([$group, $point], ['', '.'], $formatted);
    }

    public function formatNumber(float|string $number, int $decimals = -1): string
    {
        [$point, $group] = $this->separators();
        if (is_string($number)) {
            [$integer, $fraction] = explode('.', $number . '.');
            $whole = preg_replace('/\B(?=(?:\d{3})+$)/', $group, $integer);
            $fraction = rtrim($fraction, '0');
            $formatted = $fraction === '' ? $whole : $whole . $point . $fraction;
            return $formatted === '-0' ? '0' : $formatted;
        }
        if (!is_finite($number)) {
            throw new OverflowException('Result outside numeric range');
        }
        // A unit ratio such as 1 / 1e-9 may be one floating-point step below an integer.
        if (abs($number - round($number)) <= abs($number) * PHP_FLOAT_EPSILON * 2) {
            $number = round($number);
        }
        $decimals = $this->precision($number, $decimals);
        $formatted = number_format($number, $decimals, $point, $group);
        if ($decimals) {
            $formatted = rtrim(rtrim($formatted, '0'), $point);
        }
        return $formatted === '-0' ? '0' : $formatted;
    }

    private function precision(float $number, int $decimals): int
    {
        if ($decimals < 0) {
            $decimals = (int) $this->getSetting('decimals', 8);
        }
        $decimals = max(0, min(16, $decimals));
        // Retain leading fractional zeroes in tiny rates and SI conversions.
        if ($decimals && abs($number) < 0.1 && $number != 0) {
            $decimals += (int) -floor(log10(abs($number))) - 1;
        }
        // Beyond 15 significant digits a double can expose binary rounding as extra decimals.
        if (abs($number) >= 1) {
            $decimals = min($decimals, max(0, 14 - (int) floor(log10(abs($number)))));
        }
        return min(340, $decimals);
    }
}
