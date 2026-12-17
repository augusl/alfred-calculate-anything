<?php

namespace Workflow\Tools;

class Percentage extends Calculator
{
    protected const SECTION = 'percentage';

    public function processQuery(): array
    {
        $query = preg_replace('/(?<=\p{Han}) +(?=[\p{Han}%])/u', '', $this->query);
        $query = trim(strtr($query, $this->aliases()));
        if (substr_count($query, '%') !== 1) {
            return [];
        }
        $number = $this->workflow->numberPattern();
        if (preg_match("~^($number) *% *($number)$~uD", $query, $match)) {
            return $this->compare($this->workflow->cleanupNumber($match[1]), $this->workflow->cleanupNumber($match[2]));
        }
        $words = $this->wordPattern();
        if (!preg_match("~^($number) *(%?) *([+-]|$words) *($number) *%?$~uD", $query, $match)) {
            return [];
        }
        $left = $this->workflow->cleanupNumber($match[1]);
        $right = $this->workflow->cleanupNumber($match[4]);
        $operator = $match[3];
        if ($match[2] && in_array($operator, ['+', '-'], true)) {
            return [];
        }
        $portion = $left * ($right / 100);
        $result = match ($operator) {
            '+' => $left + $portion,
            '-' => $left - $portion,
            default => $portion,
        };
        return [$this->numberItem($this->workflow->formatNumber($result))];
    }

    private function compare(float $left, float $right): array
    {
        if ($right == 0) {
            return $this->invalid($this->lang['zero']);
        }
        $first = $this->workflow->formatNumber($left);
        $second = $this->workflow->formatNumber($right);
        $ratio = $this->workflow->formatNumber($left / $right * 100);
        $items = [$this->numberItem($ratio, sprintf($this->lang['result'], $first, "$ratio%", $second))];
        if ($left != 0) {
            $increase = $this->workflow->formatNumber(($right - $left) / $left * 100);
            $items[] = $this->numberItem($increase, sprintf($this->lang['increase'], $first, $second, "$increase%"));
        }
        $decrease = $this->workflow->formatNumber(($right - $left) / $right * 100);
        $items[] = $this->numberItem($decrease, sprintf($this->lang['decrease'], $second, $first, "$decrease%"));
        foreach ($items as &$item) {
            $item['arg'] .= '%';
        }
        return $items;
    }
}
