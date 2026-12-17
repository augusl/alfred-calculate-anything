<?php

namespace Workflow\Tools;

use Workflow\CalculateAnything;

/** CoinMarketCap IDs stay stable when names, market ranks and ticker ownership change. */
class Cryptocurrency extends Calculator
{
    protected const SECTION = 'crypto_currency';
    private static array $assets;
    private static array $symbols = [];
    private array $custom = [];

    public function __construct(CalculateAnything $workflow, string $query)
    {
        parent::__construct($workflow, $query);
        if (!isset(self::$assets)) {
            $json = file_get_contents(\Alfred\workflowDir('/data/crypto-currencies.json'));
            self::$assets = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
            foreach (self::$assets as $slug => [, $code]) {
                self::$symbols[mb_strtolower($code, 'UTF-8')] ??= $slug;
            }
        }

        $custom = $workflow->getSetting('custom_cryptocurrencies', []);
        $codes = is_array($custom) ? $custom : preg_split('/[,|，]/u', (string) $custom);
        foreach ($codes as $symbol) {
            if (is_string($symbol) && preg_match('/^[a-z0-9.$_-]{1,32}$/iD', trim($symbol))) {
                $this->custom[strtolower(trim($symbol))] = strtoupper(trim($symbol));
            }
        }
    }

    public function processQuery(): array
    {
        return $this->workflow->getCalculator('currency', $this->query)->processQuery();
    }

    /** @return array{string, int|string, string}|null Display label, CMC ID or custom symbol, and slug. */
    public function resolve(string $name): ?array
    {
        if (str_starts_with($name, '@')) {
            return $this->bySlug(substr($name, 1));
        }
        $code = mb_strtolower($this->keywords[$name] ?? $name, 'UTF-8');
        if ($code === 'sats') {
            return ['sats', 1, 'bitcoin'];
        }
        $slug = self::$symbols[$code] ?? str_replace(' ', '-', $code);
        if (!isset(self::$assets[$slug]) && isset($this->custom[$code])) {
            $symbol = $this->custom[$code];
            return [$symbol, $symbol, $code];
        }
        return $this->bySlug($slug);
    }

    private function bySlug(string $slug): ?array
    {
        if (!isset(self::$assets[$slug])) {
            return null;
        }
        [$id, $symbol] = self::$assets[$slug];
        $primary = self::$symbols[mb_strtolower($symbol, 'UTF-8')];
        $label = $primary === $slug && $symbol !== 'SATS' ? $symbol : "$symbol ($slug)";
        return [$label, $id, $slug];
    }
}
