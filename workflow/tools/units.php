<?php

namespace Workflow\Tools;

class Units extends Calculator
{
    protected const SECTION = 'units';

    // Factors are relative to the base unit of each category. Temperatures use offsets below.
    private const UNITS = [
        'length' => [ // m
            'm' => 1, //meter
            'km' => 1000, //kilometer
            'dm' => 0.1, //decimeter
            'cm' => 0.01, //centimeter
            'mm' => 0.001, //milimeter
            'μm' => 0.000001, //micrometer
            'nm' => 0.000000001, //nanometer
            'pm' => 0.000000000001, //picometer
            'in' => 0.0254, //inch
            'ft' => 0.3048, //foot
            'yd' => 0.9144, //yard
            'mi' => 1609.344, //mile
            'nmi' => 1852, //nautical miles
            'h' => 0.1016, //hand
            'ly' => 9460730472580800, //lightyear
            'au' => 149597870700, //astronomical unit
            'pc' => 30856775814913672.789139379577965, //parsec
        ],
        'area' => [ // m2
            'm2' => 1, //meter square - base unit for area
            'km2' => 1000000, //kilometer square
            'cm2' => 0.0001, //centimeter square
            'mm2' => 0.000001, //milimeter square
            'ft2' => 0.09290304, //foot square
            'mi2' => 2589988.110336, //mile square
            'ac' => 4046.8564224, //acre
            'ha' => 10000, //hectare
        ],
        'volume' => [ // l
            'l' => 1, //litre - base unit for volume
            'dm3' => 1, //cubic decimeter - litre
            'ml' => 0.001, //mililitre
            'cm3' => 0.001, //cubic centimeter - mililitre
            'hl' => 100, //hectolitre
            'kl' => 1000, //kilolitre
            'm3' => 1000, //meters cubed - kilolitre
            'pt' => 0.473176473, //pint
            'uspt' => 0.473176473, //us pint
            'ukpt' => 0.56826125, //pint
            'gal' => 3.785411784, //gallon
            'usgal' => 3.785411784, //us gallon
            'ukgal' => 4.54609, //uk gallon
            'qt' => 0.946352946, //quart
            'usqt' => 0.946352946, //us quart
            'ukqt' => 1.1365225, //uk imperial quart
            'yd3' => 764.554857984, //cubic yard
            'ft3' => 28.316846592, //cubic feet
            'in3' => 0.016387064, //cubic inches
            'floz' => 0.0295735295625, //Fluid ounces
        ],
        'weight' => [ // kg
            'kg' => 1, //kilogram - base unit for weight
            'g' => 0.001, //gram
            'mg' => 0.000001, //milligram
            'N' => 1 / 9.80665, //Newton (based on earth gravity)
            'st' => 6.35029318, //stone
            'lb' => 0.45359237, //pound
            'oz' => 0.028349523125, //ounce
            't' => 1000, //metric tonne
            'ukt' => 1016.0469088, //UK Long Ton
            'ust' => 907.18474, //US short Ton
        ],
        'speed' => [ // mps
            'mps' => 1, //meter per second - base unit for speed
            'kph' => 1 / 3.6, //kilometer per hour
            'mph' => 0.44704, //miles per hour
            'fps' => 0.3048, //feet per second
            'knot' => 1852 / 3600, //knot
        ],
        'rotation' => [ // deg
            'deg' => 1, //degrees - base unit for rotation
            'rad' => 180 / M_PI, //radian
        ],
        'temperature' => [ // k
            'k' => 1, //kelvin - base unit for temperature
            'c' => 1,
            'f' => 1,
        ],
        'pressure' => [ // pa
            'pa' => 1, //Pascal - base unit for Pressure
            'hpa' => 100, //hpa
            'kpa' => 1000, //kilopascal
            'mpa' => 1000000, //megapascal
            'bar' => 100000, //bar
            'mbar' => 100, //milibar
            'psi' => 6894.757293168, //pound-force per square inch
        ],
        'time' => [ // s
            's' => 1, //second - base unit for time
            'year' => 31536000, //year - standard year
            'month' => 2628000, //one twelfth of a 365-day year
            'week' => 604800, //week
            'day' => 86400, //day
            'hr' => 3600, //hour
            'min' => 60, //minute
            'ms' => 0.001, //millisecond
            'μs' => 0.000001, //microsecond
            'ns' => 0.000000001, //nanosecond
        ],
        'energy' => [ // j
            'j' => 1, //joule - base unit for energy
            'kj' => 1000, //kilojoule
            'mj' => 1000000, //megajoule
            'cal' => 4.184, //thermochemical calorie
            'kcal' => 4184,
            'Nm' => 1, //newton meter
            'ftlb' => 1.3558179483314, //foot pound
            'whr' => 3600, //watt hour
            'kwhr' => 3600000, //kilowatt hour
            'mwhr' => 3600000000, //megawatt hour
            'mev' => 1.602176634e-13, //mega electron volt
        ],
        'power' => [ // w
            'w' => 1, //watt - base unit for power
            'kw' => 1000, // kilowatt
            'ps' => 735.5, //metric horsepower
            'hp' => 745.7, // mechanical horsepower
        ],
    ];

    private function fractionUnits()
    {
        return [
            'm' => 'cm',
            'km' => 'm',
            'dm' => 'cm',
            'cm' => 'mm',
            'mm' => 'μm',
            'μm' => 'nm',
            'nm' => 'pm',
            'ft' => 'in',
            'yd' => 'in',
            'mi' => 'ft',
            'l' => 'ml',
            'pt' => 'floz',
            'uspt' => 'floz',
            'ukpt' => 'floz',
            'gal' => 'qt',
            'qt' => 'pt',
            'usqt' => 'uspt',
            'ukqt' => 'ukpt',
            'usgal' => 'usqt',
            'ukgal' => 'ukqt',
            'kg' => 'g',
            'g' => 'mg',
            'st' => 'lb',
        ];
    }

    protected function aliases(): array
    {
        $aliases = parent::aliases() + ['n' => 'N'];
        foreach ($this->translatedNames() as $code => $label) {
            if (self::isSymbol(strtolower($code))) {
                $aliases[mb_strtolower($label)] ??= $code;
            }
        }
        return $aliases;
    }

    public function processQuery(): array
    {
        $input = $this->workflow->amount($this->query);
        if (!$input) {
            return [];
        }
        [$amount, $text] = $input;
        $text = strtr($text, ['²' => '2', '³' => '3', '^2' => '2', '^3' => '3', 'µ' => 'μ']);
        $aliases = $this->aliases();
        $pair = $this->pair($text, static fn($name) => self::isSymbol(strtolower($aliases[$name] ?? $name)) ? $name : null);
        if (!$pair) {
            return [];
        }
        [$source, $target] = $pair;
        // In Swedish, "sek" means seconds unless both arguments are currency codes.
        $currency = $this->workflow->getTranslation('currency');
        if (isset($currency[strtoupper($source)], $currency[strtoupper($target)])) {
            return [];
        }
        $from = $this->symbol($source, $aliases[$target] ?? $target, $aliases);
        $dest = $this->symbol($target, $aliases[$source] ?? $source, $aliases);
        foreach (self::UNITS as $category => $group) {
            if (isset($group[$from], $group[$dest])) {
                return $this->convert($amount, $from, $dest, $category, $group);
            }
        }
        return $this->invalid(sprintf($this->lang['error'], $from, $dest));
    }

    public static function isSymbol(string $name): bool
    {
        static $symbols = null;
        $symbols ??= array_change_key_case(array_merge(...array_values(self::UNITS)));
        return isset($symbols[$name]);
    }

    private function symbol(string $name, string $other, array $aliases): string
    {
        // Disambiguate abbreviations, never reinterpret an explicit "hand" or "nanometer".
        return match (true) {
            $name === 'h' && isset(self::UNITS['time'][$other]) => 'hr',
            $name === 'nm' && isset(self::UNITS['energy'][$other]) => 'Nm',
            default => $aliases[$name] ?? $name,
        };
    }

    private function convert(float $amount, string $source, string $target, string $category, array $units): array
    {
        $value = $category === 'temperature'
            ? $this->temperature($amount, $source, $target)
            : $amount * ($units[$source] / $units[$target]);
        $label = $category === 'time' ? $this->timeUnit($target, $value) : $target;
        $formatted = $this->workflow->formatNumber($value, $category === 'temperature' ? 2 : -1);
        $items = [$this->unitItem($formatted, "$formatted $label")];

        return $this->addFraction($items, $value, $target, $units);
    }

    private function temperature(float $amount, string $source, string $target): float
    {
        $celsius = match ($source) {
            'k' => $amount - 273.15,
            'f' => ($amount - 32) * 5 / 9,
            default => $amount,
        };
        return match ($target) {
            'k' => $celsius + 273.15,
            'f' => $celsius * 9 / 5 + 32,
            default => $celsius,
        };
    }

    private function addFraction(array $items, float $value, string $label, array $units): array
    {
        $smaller = $this->fractionUnits()[$label] ?? null;
        if (!$smaller || abs($value) < 1 || abs($value) >= 1e14 || abs($value - round($value)) <= 1e-9) {
            return $items;
        }
        $whole = (int) $value;
        $perUnit = $units[$label] / $units[$smaller];
        // Round in the smaller unit so a repeating fraction of a foot can still yield exact inches.
        $total = abs($value) * $perUnit;
        $remaining = $total - abs($whole) * $perUnit;
        $precision = max(0, 14 - (int) floor(log10($total)));
        $part = $this->workflow->formatNumber(round($remaining, $precision));
        // A rounded whole unit is already displayed in the first row.
        if ($part !== '0' && $part !== $this->workflow->formatNumber($perUnit)) {
            $whole = $this->workflow->formatNumber($whole, 0);
            $items[] = $this->unitItem($items[0]['arg'], "$whole $label, $part $smaller");
        }
        return $items;
    }

    private function timeUnit(string $symbol, float $value): string
    {
        $keys = ['s' => 'second', 'min' => 'minute', 'hr' => 'hour', 'ms' => 'millisecond',
            'μs' => 'microsecond', 'ns' => 'nanosecond'];
        $key = $keys[$symbol] ?? $symbol;
        $lang = $this->workflow->getTranslation('time');
        return $lang[$key . (abs($value) == 1 ? '' : 's')] ?? $this->lang[$symbol] ?? $symbol;
    }

    private function unitItem(string $value, string $title): array
    {
        $item = $this->numberItem($value, $title);
        $item['mods']['alt'] = ['valid' => true, 'arg' => $title, 'subtitle' => $this->lang['alt']];
        return $item;
    }

    public function listAvailable(): array
    {
        $items = [];
        foreach (self::UNITS as $category => $data) {
            foreach (array_keys($data) as $symbol) {
                $name = $this->lang[$symbol] ?? $symbol;
                $items[] = [
                    'title' => "$name = $symbol",
                    'subtitle' => sprintf($this->lang['belongs_to'], $symbol, $this->lang[$category]),
                    'arg' => $symbol,
                    'match' => "$symbol $name",
                    'autocomplete' => $name,
                ];
            }
        }
        return $items;
    }
}
