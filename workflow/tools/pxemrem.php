<?php

namespace Workflow\Tools;

class PXEmRem extends Calculator
{
    protected const SECTION = 'units';

    public function processQuery(): array
    {
        $input = $this->workflow->amount($this->query);
        if (!$input) {
            return [];
        }
        [$amount, $text] = $input;
        $text = strtr($text, $this->workflow->getKeywords('pxemrem'));
        $words = $this->wordPattern();
        $number = $this->workflow->numberPattern();
        $unit = '(px|rem|em|pt)';
        if (!preg_match("~^$unit(?: *(?:$words)? *$unit)?(?: *base *($number)(?: *px)?)?$~uD", $text, $match)) {
            return [];
        }

        $source = $match[1];
        $target = $match[2] ?? '';
        $pixels = isset($match[3])
            ? $this->workflow->cleanupNumber($match[3])
            : $this->pixelBase();
        if ($pixels <= 0 || !is_finite($pixels)) {
            return $this->invalid($this->lang['invalid_base']);
        }
        $factors = ['px' => 1, 'em' => $pixels, 'rem' => $pixels, 'pt' => 4 / 3];
        $targets = $target ? [$target] : array_diff(array_keys($factors), [$source]);
        $items = [];
        foreach ($targets as $dest) {
            $value = $amount * $factors[$source] / $factors[$dest];
            $item = $this->numberItem($this->workflow->formatNumber($value));
            $item['title'] = $item['arg'] .= $dest;
            $items[] = $item;
        }
        return $items;
    }

    private function pixelBase(): float
    {
        $base = $this->workflow->getSetting('base_pixels', '16px');
        if (!is_string($base)) {
            return 0;
        }
        $value = trim(preg_replace('/px$/iD', '', trim($base)));
        if (preg_match('~^' . $this->workflow->numberPattern() . '$~D', $value)) {
            return $this->workflow->cleanupNumber($value);
        }
        // Older settings also accept a decimal separator different from the query locale.
        return preg_match('/^\d*[.,]\d+$/D', $value) ? (float) str_replace(',', '.', $value) : 0;
    }
}
