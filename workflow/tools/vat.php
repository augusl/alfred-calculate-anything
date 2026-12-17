<?php

namespace Workflow\Tools;

class Vat extends Calculator
{
    protected const SECTION = 'vat';

    public function processQuery(): array
    {
        $input = $this->workflow->amount($this->query);
        if (!$input) {
            return [];
        }
        [$amount, $text] = $input;
        $aliases = $this->aliases();
        $aliases[mb_strtolower($this->lang['vat'])] = 'vat';
        $text = strtolower(strtr($text, $aliases));
        if (!preg_match('/^([+-]) *vat$/D', $text, $action)) {
            return [];
        }
        $items = $this->calculate($amount);
        $item = $items[$action[1] === '+' ? 1 : 2] ?? null;
        if (!$item) {
            return $items;
        }
        $item['title'] = $item['arg'];
        return [$item];
    }

    public function keywordQuery(): array
    {
        $words = $this->wordPattern();
        $number = $this->workflow->numberPattern();
        if (!preg_match("~^(?:(?:$words) *)?($number)$~uD", $this->query, $matches)) {
            return $this->invalid($this->lang['empty']);
        }
        return $this->calculate($this->workflow->cleanupNumber($matches[1]));
    }

    private function calculate(float $amount): array
    {
        $rate = $this->workflow->getSetting('vat_percentage', '16%');
        if (!is_string($rate) || !preg_match('/^(\d+|\d*[.,]\d+)\s*%?$/D', trim($rate), $match)) {
            return $this->invalid($this->lang['invalid_rate']);
        }
        // Rates are ungrouped. Do not guess whether a single group means 1 or 1000 percent.
        $group = $this->workflow->getSetting('decimal_separator') === 'comma' ? '.' : ',';
        if (preg_match('/^\d{1,3}[' . $group . ']\d{3}$/D', $match[1])) {
            return $this->invalid($this->lang['invalid_rate']);
        }
        $percent = (float) str_replace(',', '.', $match[1]);
        $tax = $amount * ($percent / 100);
        $values = [
            'result' => $tax,
            'plus' => $amount + $tax,
            'minus' => $amount / (1 + $percent / 100),
        ];
        $base = $this->workflow->formatNumber($amount);
        $label = $this->workflow->formatNumber($percent) . '%';
        $items = [];
        foreach ($values as $name => $value) {
            $formatted = $this->workflow->formatNumber($value);
            $item = $this->numberItem($formatted, sprintf($this->lang[$name], $base, $formatted));
            $item['subtitle'] = $name === 'result'
                ? sprintf($this->lang['subtitle'], $label)
                : sprintf($this->lang[$name . '_subtitle'], $base, $label);
            $items[] = $item;
        }
        return $items;
    }
}
