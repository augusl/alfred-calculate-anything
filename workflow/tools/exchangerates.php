<?php

namespace Workflow\Tools;

use Workflow\CalculateAnything;

class ExchangeRates
{
    public function __construct(private CalculateAnything $workflow)
    {
    }

    public function fiat(): array
    {
        $lang = $this->workflow->getTranslation('currency');
        $public = $this->workflow->getSetting('currency_provider') === 'frankfurter';
        $provider = $public ? 'frankfurter' : 'fixer';
        $key = $this->key('fixer_apikey');
        if (!$public && $key === '') {
            return ['error' => $lang['nofixerapikey_title']];
        }
        $cache = \Alfred\readCache($provider);
        $rates = $this->fiatRates($cache);
        if ($rates && $this->fresh($cache, 'currency_cache_hours')) {
            return $rates;
        }
        if (!\Alfred\getVariable('rerun')) {
            return ['error' => $lang['updating_rates'], 'rerun' => 0.2];
        }

        $preferred = $cache['source'] ?? $this->workflow->getSetting('fixer_source_api');
        $data = $public ? $this->frankfurter($lang) : $this->fixer($key, $preferred === 'fixer_apilayer');
        if (!$data) {
            return ['error' => $lang['fetch_error']];
        }
        \Alfred\writeCache($provider, $data + ['success' => true, 'last_updated' => time()]);
        return $data['rates'];
    }

    private function fixer(string $key, bool $apilayer): array
    {
        $providers = ['fixer_io', 'fixer_apilayer'];
        foreach ($apilayer ? array_reverse($providers) : $providers as $source) {
            $response = $source === 'fixer_io'
                ? $this->workflow->doRequest('https://data.fixer.io/api/latest?access_key=' . rawurlencode($key))
                : $this->workflow->doRequest('https://api.apilayer.com/fixer/latest', ["apikey: $key"]);
            $rates = $this->fiatRates($response);
            if ($rates) {
                return ['base' => $response['base'], 'rates' => $rates, 'source' => $source];
            }
        }
        return [];
    }

    private function frankfurter(array $currencies): array
    {
        $rows = $this->workflow->doRequest('https://api.frankfurter.dev/v2/rates?base=USD');
        $rates = [];
        foreach ($rows as $row) {
            $code = $row['quote'] ?? null;
            if (($row['base'] ?? null) === 'USD' && is_string($code) && isset($currencies[$code]) && $this->positive($row['rate'] ?? null)) {
                $rates[$code] = (float) $row['rate'];
            }
        }
        return $rates ? ['base' => 'USD', 'rates' => ['USD' => 1] + $rates] : [];
    }

    private function fiatRates(array $response): array
    {
        $base = $response['base'] ?? '';
        $rates = $response['rates'] ?? [];
        if (empty($response['success']) || !is_string($base) || !preg_match('/^[A-Z]{3}$/D', $base) || !is_array($rates)) {
            return [];
        }
        $valid = [];
        foreach ($rates as $symbol => $price) {
            if (preg_match('/^[A-Z]{3}$/D', $symbol) && $this->positive($price)) {
                $valid[$symbol] = (float) $price;
            }
        }
        return $valid ? [$base => 1] + $valid : [];
    }

    /** @param array<string, int|string> $assets Labels mapped to CMC IDs or custom tickers. */
    public function crypto(array $assets): array
    {
        $lang = $this->workflow->getTranslation('crypto_currency');
        $key = $this->key('coinmarket_apikey');
        if ($key === '' && !in_array($this->workflow->getSetting('crypto_public_api'), [true, '1'], true)) {
            return ['error' => $lang['noapikey_title']];
        }

        $cache = $this->freshQuotes(\Alfred\readCache('coinmarketcap'));
        $keys = [];
        $missing = [];
        foreach ($assets as $label => $reference) {
            $field = is_int($reference) ? 'id' : 'symbol';
            // Pre-4.2.1 symbol keys may contain a price selected from a case-sensitive subset.
            $index = $field === 'id' ? "id:$reference" : "custom:$reference";
            $keys[$label] = $index;
            if (!isset($cache[$index])) {
                $missing[$field][$reference] = $index;
            }
        }
        // CMC accepts IDs or symbols per request, never both together.
        foreach ($missing as $field => $requested) {
            $new = $this->fetchQuotes($field, $requested, $key, $lang);
            if (isset($new['error'])) {
                return $new;
            }
            $cache = $new + $cache;
            \Alfred\updateCache('coinmarketcap', fn(array $latest) => ['quotes' => $new + $this->freshQuotes($latest)]);
        }
        return array_map(static fn($index) => $cache[$index], $keys);
    }

    private function fetchQuotes(string $field, array $requested, string $key, array $lang): array
    {
        if (!\Alfred\getVariable('rerun')) {
            return ['error' => $lang['updating_rates'], 'rerun' => 0.2];
        }
        $query = http_build_query([$field => implode(',', array_keys($requested)), 'convert' => 'USD']);
        $path = $key === '' ? '/public-api' : '';
        $response = $this->workflow->doRequest(
            "https://pro-api.coinmarketcap.com$path/v3/cryptocurrency/quotes/latest?$query",
            $key === '' ? [] : ["X-CMC_PRO_API_KEY: $key"]
        );
        if (($response['status']['error_code'] ?? null) === 429) {
            return ['error' => $lang['rate_limit']];
        }
        if (!empty($response['status']['error_code']) || !is_array($response['data'] ?? null)) {
            return ['error' => $lang['fetch_error']];
        }
        $quotes = $this->quotes($response['data'], $field, $requested);
        return count($quotes) === count($requested) ? $quotes : ['error' => $lang['nosymbol_title']];
    }

    private function freshQuotes(array $cache): array
    {
        // Old symbol-only prices cannot reliably identify the asset that was quoted.
        $quotes = $cache['quotes'] ?? [];
        $result = [];
        foreach (is_array($quotes) ? $quotes : [] as $index => $quote) {
            if (str_starts_with((string) $index, 'symbol:') || !is_array($quote) || !$this->positive($quote['price'] ?? null)) {
                continue;
            }
            if (isset($quote['last_updated']) && $this->fresh($quote, 'cryptocurrency_cache_hours', 1)) {
                $result[$index] = [
                    'price' => (float) $quote['price'],
                    'name' => is_string($quote['name'] ?? null) ? $quote['name'] : '',
                    'last_updated' => $quote['last_updated'],
                ];
            }
        }
        return $result;
    }

    private function quotes(array $data, string $field, array $requested): array
    {
        $quotes = [];
        $seen = [];
        foreach ($data as $entry) {
            $index = $this->quoteIndex($entry, $field, $requested);
            if ($index === null) {
                continue;
            }
            // Do not guess between several active assets with the same custom ticker.
            if (isset($seen[$index])) {
                unset($quotes[$index]);
                continue;
            }
            $seen[$index] = true;
            $price = $this->usdPrice($entry['quote'] ?? null);
            if ($price !== null) {
                $quotes[$index] = [
                    'name' => is_string($entry['name'] ?? null) ? $entry['name'] : '',
                    'price' => $price,
                    'last_updated' => time(),
                ];
            }
        }
        return $quotes;
    }

    private function quoteIndex(mixed $entry, string $field, array $requested): ?string
    {
        if (!is_array($entry) || !($entry['is_active'] ?? true) || !empty($entry['is_fiat'])) {
            return null;
        }
        $value = $entry[$field] ?? null;
        if (!is_int($value) && !is_string($value)) {
            return null;
        }
        // Custom tickers are stored in uppercase. Built-in IDs must match exactly.
        if ($field === 'symbol') {
            $value = strtoupper((string) $value);
        }
        return $requested[$value] ?? null;
    }

    private function usdPrice(mixed $quotes): ?float
    {
        if (!is_array($quotes)) {
            return null;
        }
        foreach ($quotes as $currency => $quote) {
            $price = $quote['price'] ?? null;
            if (($currency === 'USD' || ($quote['symbol'] ?? '') === 'USD') && $this->positive($price)) {
                return (float) $price;
            }
        }
        return null;
    }

    private function fresh(array $entry, string $option, int $default = 24): bool
    {
        $hours = $this->workflow->getSetting($option, $default);
        $updated = $entry['last_updated'] ?? $entry['timestamp'] ?? null;
        $lifetime = (is_numeric($hours) && $hours >= 0 ? $hours : $default) * 3600;
        return is_numeric($updated) && $updated <= time() && time() - $updated < $lifetime;
    }

    private function key(string $name): string
    {
        $key = $this->workflow->getSetting($name);
        return is_string($key) && !preg_match('/[\r\n]/', $key) ? trim($key) : '';
    }

    private function positive(mixed $price): bool
    {
        return is_numeric($price) && is_finite((float) $price) && (float) $price > 0;
    }
}
