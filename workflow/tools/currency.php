<?php

namespace Workflow\Tools;

class Currency extends Calculator
{
    protected const SECTION = 'currency';
    private const SATS_PER_BTC = 100000000;
    private array $fiat;
    private array $names;
    private ?Cryptocurrency $coins = null;
    private array $references = [];

    public function currencies(): array
    {
        return array_filter($this->lang, static fn($key) => preg_match('/^[A-Z]{3}$/D', $key), ARRAY_FILTER_USE_KEY);
    }

    private function prepareNames(): void
    {
        $this->names = [];
        foreach ($this->translatedNames() as $code => $name) {
            if (!isset($this->fiat[$code])) {
                continue;
            }
            foreach (explode('|', $name) as $part) {
                $this->names[\Alfred\cleanQuery($part)] ??= $code;
            }
        }
        foreach ($this->aliases() as $alias => $code) {
            $this->names[mb_strtolower($alias)] = $code;
        }
    }

    public function getCorrectCurrency(string $name): ?string
    {
        $this->fiat ??= $this->currencies();
        $code = strtoupper($name);
        if (isset($this->fiat[$code])) {
            return $code;
        }
        if (!isset($this->names)) {
            $this->prepareNames();
        }
        $code = $this->names[mb_strtolower($name)] ?? '';
        return isset($this->fiat[$code]) ? $code : null;
    }

    private function resolve(string $name): ?string
    {
        $fiat = $this->getCorrectCurrency($name);
        if ($fiat || $name === '') {
            return $fiat;
        }
        $this->coins ??= new Cryptocurrency($this->workflow, $this->query);
        $coin = $this->coins->resolve($name);
        if ($coin === null) {
            return null;
        }
        [$label, $reference, $slug] = $coin;
        if (isset($this->fiat[$label])) {
            $label .= " ($slug)";
        }
        $this->references[$label] = $reference;
        return $label;
    }

    public function getBaseCurrency(): array
    {
        $base = $this->workflow->getSetting('base_currency', 'USD');
        $codes = is_array($base) ? $base : preg_split('/[,|，]/u', (string) $base);
        $targets = [];
        foreach ($codes as $code) {
            $target = is_string($code) ? $this->getCorrectCurrency(trim($code)) : null;
            if ($target) {
                $targets[$target] = $target;
            }
        }
        return array_values($targets) ?: ['USD'];
    }

    public function processQuery(): array
    {
        $input = $this->workflow->amount($this->query);
        if (!$input) {
            return [];
        }
        return $this->numericTicker() ?? $this->conversion($input[0], $input[1]);
    }

    private function conversion(float $amount, string $text): array
    {
        // Ignore ambiguous input such as "1 42" or "1 ft". An explicit target still works.
        if (preg_match('/^\d+$/D', $text) || Units::isSymbol($text) || DataStorage::isSymbol($text)) {
            return [];
        }
        // Resolve "us dollars" as USD before trying US (a token) and dollars separately.
        $source = $this->getCorrectCurrency($text);
        $pair = $source ? null : $this->currencyPair($text);
        if ($pair) {
            return $this->convert($amount, $pair[0], [$pair[1]]);
        }
        if (str_contains('+-*/', $text[0])) {
            return [];
        }
        $source ??= $this->resolve($text);
        return $source ? $this->convert($amount, $source, $this->getBaseCurrency()) : [];
    }

    private function currencyPair(string $text): ?array
    {
        $pair = $this->pair($text, $this->resolve(...));
        // "bitcoin cash" is also a complete asset name, even though CASH has its own ticker.
        return $pair && !$this->coins?->resolve($text) ? $pair : null;
    }

    /** Check the last thousands group before "in" or "as" can be mistaken for a ticker. */
    private function numericTicker(): ?array
    {
        $number = $this->workflow->numberPattern();
        if (!preg_match("~^($number) (\d{3}\D.*)$~uD", $this->query, $parts)) {
            return null;
        }
        $amount = $this->workflow->cleanupNumber($parts[1]);
        $text = $parts[2];
        // "1 888 USD" is 1888 USD. "1 888 in USD" and "1 401JK" name assets.
        if ($text[3] === ' ') {
            $pair = $this->explicitPair($text, $this->resolve(...));
            return $pair ? $this->convert($amount, $pair[0], [$pair[1]]) : null;
        }
        return $this->conversion($amount, $text) ?: null;
    }

    private function convert(float $amount, string $source, array $targets): array
    {
        if ($targets === [$source]) {
            return [$this->result($amount, 1, $source, $source)];
        }

        if ($source === 'BTC' && $targets === ['sats']) {
            return [$this->result($amount, self::SATS_PER_BTC, $source, 'sats')];
        }
        if ($source === 'sats' && $targets === ['BTC']) {
            return [$this->result($amount, 1 / self::SATS_PER_BTC, $source, 'BTC')];
        }
        $coins = [];
        $fiat = [];
        foreach (array_unique([$source, ...$targets]) as $label) {
            if (isset($this->fiat[$label])) {
                $fiat[] = $label;
                continue;
            }
            $coins[$label] = $this->references[$label];
        }
        return $this->exchange($amount, $source, $targets, $coins, $fiat);
    }

    private function exchange(float $amount, string $source, array $targets, array $coins, array $fiat): array
    {
        $rates = new ExchangeRates($this->workflow);
        $prices = $coins ? $rates->crypto($coins) : [];
        if (isset($prices['error'])) {
            return $this->error($prices);
        }

        // Crypto quotes are in USD. Two fiat values can instead use Fixer's base directly.
        $exchange = array_diff($fiat, ['USD']) ? $rates->fiat() : ['USD' => 1];
        // A missing Fixer rate must not hide a usable USD quote or a same-currency result.
        $units = $coins && !isset($exchange['USD']) ? ['USD' => 1] : $exchange;
        $names = [];
        foreach ($prices as $label => $quote) {
            $scale = $label === 'sats' ? self::SATS_PER_BTC : 1;
            $units[$label] = $scale * $units['USD'] / $quote['price'];
            $names[$label] = $quote['name'];
        }
        $items = $this->results($amount, $source, $targets, $units, $names, $exchange['error'] ?? '');
        if (isset($exchange['rerun'])) {
            $items['rerun'] = $exchange['rerun'];
        }
        return $items;
    }

    private function results(float $amount, string $source, array $targets, array $units, array $names, string $message): array
    {
        $items = [];
        foreach ($targets as $target) {
            if ($source === $target) {
                $items[] = $this->result($amount, 1, $source, $target);
                continue;
            }
            if (empty($units[$source]) || empty($units[$target])) {
                $missing = empty($units[$source]) ? $source : $target;
                $error = $message ?: sprintf($this->lang['unavailable'], $missing);
                $items[] = $this->invalid(count($targets) > 1 ? "$target · $error" : $error)[0];
                continue;
            }
            $rate = $units[$target] / $units[$source];
            $items[] = $this->result($amount, $rate, $source, $target, $names[$target] ?? $names[$source] ?? '');
        }
        return $items;
    }

    private function error(array $response): array
    {
        $items = $this->invalid($response['error']);
        if (isset($response['rerun'])) {
            $items['rerun'] = $response['rerun'];
        }
        return $items;
    }

    private function result(float $amount, float $rate, string $source, string $target, string $name = ''): array
    {
        $crypto = !isset($this->fiat[$source]) || !isset($this->fiat[$target]);
        $precision = $crypto ? $this->workflow->getSetting('crypto_decimals', -1) : $this->workflow->getSetting('currency_decimals', 2);
        $value = $this->workflow->formatNumber($amount * $rate, (int) $precision);
        $single = $this->workflow->formatNumber($rate);
        $item = $this->numberItem($value, "$value $target");
        $item['subtitle'] = "1 $source = $single $target" . ($name ? " · $name" : '');
        $item['mods']['alt'] = [
            'arg' => $this->workflow->plainNumber($single),
            'valid' => true,
            'subtitle' => $this->lang['alt'],
        ];
        if (isset($this->fiat[$target]) && is_file(\Alfred\workflowDir("/flags/$target.png"))) {
            $item['icon'] = ['path' => "flags/$target.png"];
        }
        return $item;
    }

    public function listAvailable(): array
    {
        $items = [];
        foreach ($this->currencies() as $code => $name) {
            $items[] = [
                'title' => $code,
                'subtitle' => str_replace('|', ' / ', $name),
                'arg' => $code,
                'match' => "$code $name",
                'autocomplete' => explode('|', $name)[0],
            ];
        }
        return $items;
    }
}
