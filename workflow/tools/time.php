<?php

namespace Workflow\Tools;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use ValueError;

class Time extends Calculator
{
    protected const SECTION = 'time';
    private const DURATION = '(?:year|month|fortnight|week|weekday|day|hour|minute|second|millisecond|microsecond)s?';
    private const DAY_NAME = '(?:mon|tue|wed|thu|fri|sat|sun|monday|tuesday|wednesday|thursday|friday|saturday|sunday)';
    private const DAY_PHRASE = '(?:(?:(?:next|last|previous|this|first|second|third|fourth|fifth) )?'
        . self::DAY_NAME . '|today|tomorrow|yesterday)\b';
    private const NUMERIC_DATE = '\d{1,4}-\d{1,2}-\d{1,4}';
    private const OFFSET_UNIT = '(?:' . self::DURATION . '|' . self::DAY_NAME . 's?)';
    private const QUANTITY = '\d+ *' . self::OFFSET_UNIT . '\b';
    // A year followed by a month, or a month followed by a day, belongs to a calendar date.
    private const CHINESE_UNIT = '(?:工作日|小时|小時|分钟|分鐘|天|日|星期|周|週|毫秒|微秒|秒'
        . '|月(?! *\d+ *[日号號])|年(?! *\d+ *月))';
    private const MIXED_UNIT = '(?:' . self::OFFSET_UNIT . '\b|[个個]? *' . self::CHINESE_UNIT . ')';
    private const SIGNED_QUANTITY = '(?:[+-]|加上?|[减減]去?) *\d+ *' . self::MIXED_UNIT;
    private DateTimeZone $zone;
    private DateTimeImmutable $now;

    private function timezone(): DateTimeZone
    {
        $timezone = $this->workflow->getSetting('time_zone');
        if (!$timezone || $timezone === 'none') {
            $local = is_link('/etc/localtime') ? readlink('/etc/localtime') : '';
            $timezone = str_contains($local, '/zoneinfo/')
                ? explode('/zoneinfo/', $local, 2)[1]
                : date_default_timezone_get();
        }
        return new DateTimeZone(is_string($timezone) ? $timezone : '');
    }

    public function processQuery(?DateTimeImmutable $now = null): array
    {
        try {
            $this->zone = $this->timezone();
        } catch (\DateException | \ValueError) {
            return $this->invalid($this->lang['invalid_timezone']);
        }
        $this->now = $now?->setTimezone($this->zone) ?? new DateTimeImmutable('now', $this->zone);
        try {
            if (strlen($this->query) > 512) {
                return $this->invalid($this->lang['notvalid_subtitle']);
            }
            if (WorldClock::isWorldQuery($this->query)) {
                return $this->worldClock($this->now);
            }
            if ($this->chinese()) {
                $interval = $this->chineseInterval($this->query);
                if ($interval !== null) {
                    return $interval;
                }
            }
            [$text, $target] = WorldClock::splitTarget($this->query);
            return $this->calculate($this->translateDate($text), $target);
        } catch (\DateException | \DateRangeError | \ValueError) {
            return $this->invalid($this->lang['notvalid_subtitle']);
        }
    }

    private function calculate(string $query, ?DateTimeZone $target): array
    {
        if (!$target && preg_match('/^(days?|hours?|minutes?|seconds?|milliseconds?|microseconds?) until (.+)$/D', $query, $match)) {
            return $this->until(rtrim($match[1], 's'), $match[2]);
        }
        // A minus before a quantity is an offset, even when more offsets follow it.
        if (!$target && preg_match('/^(.+) - (?!' . self::QUANTITY . ')(.+)$/D', $query, $match)) {
            return $this->difference($this->date($match[1]), $this->date($match[2]));
        }
        $date = $this->date($query);
        // PHP also recognizes abbreviations such as PST that are not IANA identifiers.
        // Match the whole query so "now PST" remains a calculation in the display zone.
        if ($date == $this->now && !is_numeric($query)) {
            $target ??= strcasecmp($query, $date->format('e')) === 0
                ? $date->getTimezone() : WorldClock::resolveZone($query);
        }
        return $this->output($date, $query, $target);
    }

    private function date(string $text): DateTimeImmutable
    {
        [$base, $offsets] = $this->splitOffsets($this->prepareDateInput($text));
        $date = $this->baseDate($base);
        foreach ($offsets as [$amount, $unit]) {
            $date = $this->shift($date, $amount, $unit);
        }
        return $date;
    }

    private function hasClock(string $text): bool
    {
        // PHP supplies midnight for relative days and weekdays without an explicit clock.
        return date_parse(preg_replace('/\b' . self::DAY_PHRASE . '/', '', $text))['hour'] !== false;
    }

    private function splitOffsets(string $text): array
    {
        // Keep dates and zones intact before a weekday. In "12:00+2 Monday" the
        // sign belongs to the calculation, so it must keep its place in the chain.
        $calendar = '(?<!\S)(?:' . self::NUMERIC_DATE . '|\d{4}-\d{1,2})';
        // A clock can carry a short offset ("09:00 +530 Monday"). Without a
        // clock "+100 Monday" counts Mondays, while "+0100" is always a zone.
        $compact = preg_match('/[+-]\d{3} /', $text) && $this->hasClock($text)
            ? '\d{3,4}' : '\d{4}|0\d{2}';
        $zone = '(?:gmt|utc)[+-]\d+(?::\d+)?|[+-](?:' . $compact . '|\d+:\d+)';
        $literal = '(?:' . $calendar . '|' . $zone . ')(?= +' . self::DAY_NAME . '\b)';
        $units = $this->chinese() ? self::MIXED_UNIT : self::OFFSET_UNIT . '\b';
        $pattern = '/' . $literal . '|([+-]) *(\d+) *(' . $units . ')/u';
        $offsets = [];
        $base = preg_replace_callback($pattern, static function ($shift) use (&$offsets) {
            if (!isset($shift[1])) {
                $token = $shift[0];
                return str_contains('+-', $token[0]) ? self::fixedOffset($token) : $token;
            }
            $offsets[] = [(int) ($shift[1] . $shift[2]), rtrim($shift[3], 's')];
            return ' ';
        }, $text);
        return [trim(preg_replace('/ +/', ' ', $base)), $offsets];
    }

    private function prepareDateInput(string $text): string
    {
        // A bare "+15" is still awaiting a unit. Use GMT+15 or +15:00 for a clock.
        if (preg_match('/^\+\d+$/D', $text)) {
            throw new ValueError('Missing date offset unit');
        }
        // Keep "12 - 31 days" available for arithmetic on short Unix timestamps.
        if (preg_match('/^(\d{1,2})-(\d{1,2}) *' . self::DURATION . '\b/', $text, $parts)) {
            $first = (int) $parts[1];
            $second = (int) $parts[2];
            if (checkdate($first, $second, 2000) || checkdate($second, $first, 2000)) {
                throw new ValueError('Ambiguous month and day');
            }
        }
        // A four-digit field can also finish a date or give the clock in "2024-03-31 1200-1 hour".
        $pattern = '/(?<!\S)\d{4}-\d+(?:-\d+)? *(' . self::OFFSET_UNIT . ')\b/';
        if (preg_match($pattern, $text, $match, PREG_OFFSET_CAPTURE)) {
            $start = $match[0][1];
            if (date_parse(substr($text, 0, $start))['month'] !== false) {
                return substr_replace($text, ' ', $start + 4, 0);
            }
            if (preg_match('/^' . self::DURATION . '$/D', $match[1][0])) {
                throw new ValueError('Missing date offset');
            }
        }
        return $text;
    }

    private function baseDate(string $text): DateTimeImmutable
    {
        if (preg_match('/^-?\d+$/D', $text)) {
            return $this->timestamp($text);
        }
        [$text, $zone] = $this->splitZone($text);
        $base = $this->now->setTimezone($zone ?? $this->zone);
        if ($text === '' || $text === 'now') {
            return $base;
        }
        $text = $this->normalizeDate($text, $base);
        $parts = date_parse($text);
        if ($zone && ($parts['is_localtime'] || preg_match('/(?<!\S)' . WorldClock::ZONE_OFFSET . '(?!\S)/', $text))) {
            throw new ValueError('Multiple time zones');
        }
        $date = $this->parseDate($text, $base, $parts);
        if (DateTimeImmutable::getLastErrors() !== false || abs($date->getOffset()) >= 86400) {
            throw new ValueError('Invalid calendar date');
        }
        $this->validateClock($text, $parts, $date);
        return $date;
    }

    /** PHP silently moves nonexistent local clocks forward across a daylight saving gap. */
    private function validateClock(string $text, array $parts, DateTimeImmutable $date): void
    {
        $relative = $parts['relative'] ?? [];
        if ($parts['hour'] === false || $parts['hour'] === 24
            || !empty($relative['hour']) || !empty($relative['minute']) || !empty($relative['second'])) {
            return;
        }
        $clock = sprintf('%02d:%02d:%02d', $parts['hour'], $parts['minute'], $parts['second']);
        if ($date->format('H:i:s') !== $clock && $this->hasClock($text)) {
            throw new ValueError('Nonexistent local time');
        }
    }

    private function parseDate(string $text, DateTimeImmutable $base, array $parts): DateTimeImmutable
    {
        // PHP silently carries the minutes of compact offsets such as +060 into the hour.
        if (($parts['zone_type'] ?? null) === 1 && preg_match('/[+-]\d[6-9]\d(?!\S)/', $text)) {
            throw new ValueError('Invalid time zone minutes');
        }
        if ($parts['year'] !== false) {
            return new DateTimeImmutable($text, $base->getTimezone());
        }
        // PHP fills missing fields before applying an inline offset or abbreviation.
        // Resolve clocks and relative dates from the same instant in the input zone.
        if ($parts['is_localtime']) {
            $zone = (new DateTimeImmutable($text))->getTimezone();
            $base = $base->setTimezone($zone);
        }
        if ($parts['month'] !== false && $parts['hour'] === false) {
            $base = $base->setTime(0, 0);
        }
        return $base->modify($text);
    }

    private function shift(DateTimeImmutable $base, int $amount, string $unit): DateTimeImmutable
    {
        // PHP can silently parse a longer quantity as a date followed by a smaller offset.
        if (abs($amount) > 9_999_999_999_999) {
            throw new ValueError('Date offset out of range');
        }
        if ($amount === 0) {
            return $base;
        }
        $result = match ($unit) {
            'year', 'month' => $this->shiftCalendar($base, $amount, $unit),
            'hour', 'minute', 'second', 'millisecond', 'microsecond' => $this->shiftClock($base, $amount, $unit),
            default => $base->modify("$amount $unit"),
        };
        // PHP counts today as the first occurrence of its own weekday.
        if ($amount === 1 && $result == $base && preg_match('/^' . self::DAY_NAME . '$/D', $unit)) {
            return $base;
        }
        if (DateTimeImmutable::getLastErrors() !== false || ($result <=> $base) !== ($amount <=> 0)) {
            throw new ValueError('Date shift overflow');
        }
        return $result;
    }

    /** Measure elapsed time even across skipped or repeated local hours. */
    private function shiftClock(DateTimeImmutable $base, int $amount, string $unit): DateTimeImmutable
    {
        if ($unit === 'millisecond' || $unit === 'microsecond') {
            // ISO intervals accept whole seconds. Keep smaller units exact in UTC.
            $utc = $base->setTimezone(new DateTimeZone('UTC'));
            return $utc->modify("$amount $unit")->setTimezone($base->getTimezone());
        }
        $duration = new DateInterval('PT' . abs($amount) . strtoupper($unit[0]));
        return $amount < 0 ? $base->sub($duration) : $base->add($duration);
    }

    /** Shift from day one so PHP cannot roll a short month into the following month. */
    private function shiftCalendar(DateTimeImmutable $base, int $amount, string $unit): DateTimeImmutable
    {
        if (abs($amount) > 120000) {
            throw new ValueError('Calendar offset out of range');
        }
        $months = $amount * ($unit === 'year' ? 12 : 1);
        $year = (int) $base->format('Y');
        $month = (int) $base->format('n');
        $target = $base->setDate($year, $month + $months, 1);
        $day = min((int) $base->format('j'), (int) $target->format('t'));
        return $base->setDate($year, $month + $months, $day);
    }

    /** Separate the zone from the clock before PHP can read "+0800 Monday" as 800 Mondays. */
    private static function fixedOffset(string $offset): string
    {
        if (!preg_match('/^' . WorldClock::ZONE_OFFSET . '$/D', $offset)) {
            throw new ValueError('Invalid time zone offset');
        }
        return ' ' . $offset;
    }

    /** PHP accepts more IANA identifiers as DateTimeZone objects than in a date string. */
    private function splitZone(string $text): array
    {
        // Keep names such as Etc/GMT+8 intact.
        $text = preg_replace_callback(
            '~(?<![a-z/])(?:gmt|utc) *([+-]\d+(?::\d+)?)(?!\S)~',
            static fn($match) => self::fixedOffset($match[1]),
            $text
        );
        $zones = WorldClock::ianaZones();
        $words = preg_split('/ +/', trim($text));
        foreach ($words as $index => $word) {
            $name = $zones[$word] ?? null;
            if ($name !== null || preg_match('/^' . WorldClock::ZONE_OFFSET . '$/D', $word)) {
                unset($words[$index]);
                return [implode(' ', $words), new DateTimeZone($name ?? $word)];
            }
        }
        return [$text, null];
    }

    private function normalizeDate(string $text, DateTimeImmutable $base): string
    {
        if (preg_match('/^(start|end) of (year|\d{4})$/D', $text, $parts)) {
            $year = $parts[2] === 'year' ? $base->format('Y') : $parts[2];
            return $year . ($parts[1] === 'start' ? '-01-01' : '-12-31 23:59:59');
        }
        // PHP reads a comma before the year as a time in "31 December, 2021".
        $text = preg_replace('/([a-z]), (?=\d{4}\b)/', '$1 ', $text);
        if (preg_match('~^(\d{1,2})/(\d{1,2})/(\d{4})(.*)$~D', $text, $parts)) {
            // Keep PHP's month/day convention for ambiguous slash dates.
            [$month, $day] = $parts[1] > 12 ? [$parts[2], $parts[1]] : [$parts[1], $parts[2]];
            $text = sprintf('%04d-%02d-%02d%s', $parts[3], $month, $day, $parts[4]);
        }
        // Validate HHMM after a date without turning "1200 seconds" into a clock.
        if (preg_match('/^' . self::NUMERIC_DATE . ' /', $text)) {
            $text = preg_replace('/ (\d{2})(\d{2})(?= ' . self::DAY_PHRASE . '|$)/D', ' $1:$2', $text);
        }
        // PHP resets a preceding clock at a weekday. Keep the whole day phrase together.
        if (preg_match('/^(.+?) (' . self::DAY_PHRASE . '.*)$/D', $text, $parts) && $this->hasClock($parts[1])) {
            return $parts[2] . ' ' . $parts[1];
        }
        return $text;
    }

    private function timestamp(string $text): DateTimeImmutable
    {
        $value = filter_var($text, FILTER_VALIDATE_INT);
        if ($value === false) {
            throw new ValueError('Invalid timestamp');
        }
        if (in_array(strlen(ltrim($text, '-')), [12, 13], true)) {
            return (new DateTimeImmutable('@0'))->modify("$value milliseconds")->setTimezone($this->zone);
        }
        $date = $this->now->setTimestamp($value);
        if ($date->getTimestamp() !== $value) {
            throw new ValueError('Timestamp overflow in local time zone');
        }
        return $date;
    }

    /** Whole words only. Chinese calendar expressions such as 1月1日 are parsed separately. */
    private function dateAliases(): array
    {
        $aliases = [];
        foreach ($this->lang as $key => $word) {
            if (preg_match('/^(?:' . self::DURATION . '|january|february|march|april|may|june|july|august|september|october|november|december)$/D', $key)) {
                $aliases[$word] ??= $key;
            }
        }
        foreach ($this->aliases() as $name => $translation) {
            if (!is_array($translation)) {
                $aliases[trim($name)] = $translation;
                continue;
            }
            foreach ($translation as $word) {
                $aliases[$word] = $name;
            }
        }
        if ($this->chinese()) {
            $aliases = array_filter($aliases, static fn($word) => !preg_match('/\p{Han}/u', $word), ARRAY_FILTER_USE_KEY);
        }
        uksort($aliases, static fn($left, $right) => strlen($right) <=> strlen($left));
        return $aliases;
    }

    public function translateDate(string $query): string
    {
        if ($query === '' || $query === 'time') {
            return 'now';
        }
        $query = WorldClock::replaceAliases($query);
        // Separate "2min减1秒" and resolve aliases before choosing the Chinese calendar year.
        $chinese = $this->chinese();
        if ($chinese) {
            $query = preg_replace('/(?<=\p{Han})(?=\p{Latin})|(?<=\p{Latin})(?=\p{Han})/u', ' ', $query);
        }
        $aliases = $this->dateAliases();
        $words = $this->wordPattern(array_keys($aliases));
        $query = preg_replace_callback(
            '~(?<!\p{L})(' . $words . ')(?!\p{L})~u',
            static fn($match) => $aliases[$match[1]],
            $query
        );
        if ($chinese) {
            $query = $this->chineseDate($query);
        }
        return trim(preg_replace('/\s+/u', ' ', $query));
    }

    private function chinese(): bool
    {
        return str_starts_with($this->workflow->getSetting('language'), 'zh_');
    }

    /** Resolve countdowns before the same 到 character can split a date range. */
    private function chineseInterval(string $query): ?array
    {
        $unit = '(天|日|小时|小時|分钟|分鐘|毫秒|微秒|秒)';
        $distance = '(?:距离|距離|距|到)';
        $remaining = '(?:还剩|還剩|还有|還有|剩下)';
        $quantity = '(?:多少|几|幾) *' . $unit;
        if (preg_match("~^$unit *(?:直到|到|至) *(.+)$~uD", $query, $parts)) {
            return $this->until(rtrim($this->keywords[$parts[1]], 's'), $this->translateDate($parts[2]));
        }
        if (preg_match("~^$distance? *([^到至]+?) *$remaining *$quantity$~uD", $query, $parts)
            || preg_match("~^$distance *(.+?) *$quantity$~uD", $query, $parts)) {
            return $this->until(rtrim($this->keywords[$parts[2]], 's'), $this->translateDate($parts[1]));
        }
        // Translate the two sides independently when the second date starts with a city.
        // A minus before a number is still ambiguous until the calendar has been parsed.
        $separator = '(?:到|至| - (?=\p{L})|-(?= *\p{Han}))';
        if (!preg_match("~^(?:从|從)? *(.+?) *$separator *(.+?)(?: *(?:$remaining|有|相差)? *$quantity)?$~uD", $query, $parts)) {
            return null;
        }
        $start = $this->date($this->translateDate($parts[1]));
        $end = $this->date($this->translateDate($parts[2]));
        $requested = isset($parts[3]) ? rtrim($this->keywords[$parts[3]], 's') : null;
        return $this->difference($start, $end, $requested);
    }

    private function chineseDate(string $query): string
    {
        // Keep a leading city outside the date grammar. Otherwise "纽约2024年"
        // reaches PHP as a relative duration of 2024 years.
        $query = trim(preg_replace('/ +/', ' ', $query));
        $prefix = '';
        $zone = null;
        if (!preg_match('/^' . self::SIGNED_QUANTITY . '/u', $query)
            && preg_match('/^((?:utc|gmt) ' . WorldClock::ZONE_OFFSET . '|\S+) (.+)$/D', $query, $parts)) {
            $zone = WorldClock::resolveZone($parts[1]);
        }
        if ($zone !== null) {
            $prefix = $parts[1] . ' ';
            $query = $parts[2];
        }
        if (preg_match('/^(\d+) *[个個]? *(' . self::CHINESE_UNIT . ') *([前后後])$/uD', $query, $parts)) {
            return $prefix . ($parts[3] === '前' ? '-' : '+') . $parts[1] . ' ' . $this->keywords[$parts[2]];
        }
        $query = $this->chineseCalendar($query, $zone);
        $aliases = [];
        foreach ($this->aliases() as $word => $value) {
            if (is_string($value) && preg_match('/\p{Han}/u', $word)) {
                $aliases[$word] = " $value ";
            }
        }
        return $prefix . strtr(str_replace(['个', '個'], '', $query), $aliases);
    }

    private function chineseCalendar(string $query, ?DateTimeZone $zone): string
    {
        // Resolve 星期一 before looking for a quantity such as "+1 星期".
        $query = preg_replace_callback('/([上下本這这]?)(?:周|週|星期)([一二三四五六日天])/u', static function ($parts) {
            $days = ['一' => 'monday', '二' => 'tuesday', '三' => 'wednesday', '四' => 'thursday',
                '五' => 'friday', '六' => 'saturday', '日' => 'sunday', '天' => 'sunday'];
            $week = match ($parts[1]) {
                '上' => 'last week',
                '下' => 'next week',
                default => 'this week',
            };
            return ' ' . $days[$parts[2]] . ' ' . $week . ' ';
        }, $query);
        $query = preg_replace_callback(
            '/(凌晨|上午|中午|下午|晚上)? *(\d{1,2}) *[点點] *(半|整|\d{1,2}(?!\d| *[年月])分?)?/u',
            $this->chineseClock(...),
            $query
        );
        // Use the same input zone for the calendar year and for the calculation.
        if ($zone === null) {
            [$base] = $this->splitOffsets($query);
            [, $zone] = $this->splitZone($base);
        }
        $year = (int) $this->now->setTimezone($zone ?? $this->zone)->format('Y');
        // Parse the calendar independently of leading shifts, keeping their order for splitOffsets().
        preg_match('/^(?:' . self::SIGNED_QUANTITY . ' *)*/u', $query, $leading);
        $query = substr($query, strlen($leading[0]));
        // Preserve explicit durations before expanding 今年. Between dates "-" starts a range.
        $query = preg_replace('/((?:\+|加上?|[减減]去?) *\d{4,}) *年(?! *\d+ *月)/u', '$1 years ', $query);
        $query = strtr($query, ['今年' => "{$year}年", '明年' => ($year + 1) . '年', '去年' => ($year - 1) . '年']);
        $query = preg_replace('/(\d{4}) *年年?初/u', ' start of $1 ', $query);
        $query = preg_replace('/(\d{4}) *年年?[末底]/u', ' end of $1 ', $query);
        $start = '(^|until |(?<=\d:\d\d) +|(?<=\S) *- *)';
        $query = preg_replace("~$start(\d{4}) *年(?! *\d+ *月)~u", ' $1 $2-01-01 ', $query);
        // A clock such as 15:00, 3点 or 3 pm cannot supply the day of the month.
        $dayPattern = '(\d++)(?! *(?:[点點:.]|[ap]\.?m(?![a-z])))(?: *[日号號])?';
        $query = preg_replace_callback(
            "~$start(?:(\d{4}) *年 *)?(\d+) *月(?: *$dayPattern)?~u",
            static function ($parts) use ($year) {
                [, $prefix, $calendarYear, $month] = $parts;
                // After a minus, only a year or a day makes this a second date.
                if (trim($prefix) === '-' && $calendarYear === '' && !isset($parts[4])) {
                    return $parts[0];
                }
                $calendarYear = $calendarYear === '' ? $year : (int) $calendarYear;
                $month = (int) $month;
                $day = (int) ($parts[4] ?? 1);
                if (!checkdate($month, $day, $calendarYear)) {
                    throw new ValueError('Invalid calendar date');
                }
                return sprintf(' %s %04d-%02d-%02d ', $prefix, $calendarYear, $month, $day);
            },
            $query
        );
        // Never translate an unconsumed calendar year into thousands of relative years.
        if (preg_match('/\d{4} *年|\d+ *年 *\d+ *月|\d+ *月 *\d+ *[日号號]/u', $query)) {
            throw new ValueError('Invalid calendar expression');
        }
        return $leading[0] . $query;
    }

    private function chineseClock(array $parts): string
    {
        $hour = (int) $parts[2];
        $minute = $parts[3] ?? 0;
        $midnight = $parts[1] === '晚上' && $hour === 12;
        $hour = $midnight ? 0 : $this->chineseHour($parts[1], $hour);
        $time = sprintf(' %02d:%02d ', $hour, $minute === '半' ? 30 : (int) $minute);
        return $midnight ? $time . '+1 day ' : $time;
    }

    private function chineseHour(string $period, int $hour): int
    {
        $time = match ($period) {
            '凌晨', '上午' => $hour === 12 ? 0 : $hour,
            '中午' => $hour === 1 ? 13 : $hour,
            '下午', '晚上' => $hour > 0 && $hour < 12 ? $hour + 12 : $hour,
            default => $hour,
        };
        $valid = match ($period) {
            '凌晨' => $time <= 6,
            '上午' => $time < 12,
            '中午' => in_array($hour, [11, 12, 1], true),
            '下午' => $time >= 12 && $time <= 18,
            '晚上' => $time === 0 || ($time >= 17 && $time <= 23),
            default => $time <= 23,
        };
        if (!$valid) {
            throw new ValueError('Conflicting time of day');
        }
        return $time;
    }

    /** PHP promotes integer arithmetic to float on overflow. intdiv requires exact integers. */
    private function intervalCount(int|float $count): int
    {
        if (!is_int($count)) {
            throw new ValueError('Time interval outside integer range');
        }
        return $count;
    }

    private function countUnits(string $unit, DateTimeImmutable $start, DateTimeImmutable $end): int
    {
        $seconds = $this->intervalCount($end->getTimestamp() - $start->getTimestamp());
        $micros = (int) $end->format('u') - (int) $start->format('u');
        // Truncate the elapsed interval toward zero, not each timestamp separately.
        if ($seconds > 0 && $micros < 0) {
            $seconds--;
            $micros += 1000000;
        } elseif ($seconds < 0 && $micros > 0) {
            $seconds++;
            $micros -= 1000000;
        }
        return match ($unit) {
            'day' => (int) $start->setTime(0, 0)->diff($end->setTime(0, 0))->format('%r%a'),
            'hour' => intdiv($seconds, 3600),
            'minute' => intdiv($seconds, 60),
            'millisecond' => $this->intervalCount($seconds * 1000 + intdiv($micros, 1000)),
            'microsecond' => $this->intervalCount($seconds * 1000000 + $micros),
            default => $seconds,
        };
    }

    private function until(string $unit, string $target): array
    {
        $date = $this->date($target)->setTimezone($this->zone);
        $count = $this->countUnits($unit, $this->now, $date);
        $name = $this->lang[$unit . (abs($count) === 1 ? '' : 's')];
        return [[
            'title' => $count . ($this->chinese() ? '' : ' ') . $name,
            'subtitle' => sprintf($this->lang['until_subtitle'], $name, $date->format('Y-m-d H:i:s')),
            'arg' => (string) $count,
        ]];
    }

    private function difference(DateTimeImmutable $start, DateTimeImmutable $end, ?string $unit = null): array
    {
        $start = $start->setTimezone($this->zone);
        $end = $end->setTimezone($this->zone);
        $span = $unit === null ? $this->span($start, $end) : abs($this->countUnits($unit, $start, $end)) . $this->lang[$unit];
        return [[
            'title' => $span,
            'arg' => $span,
            'subtitle' => sprintf($this->lang['difference_subtitle'], $start->format('Y-m-d H:i:s'), $end->format('Y-m-d H:i:s')),
        ]];
    }

    private function span(DateTimeImmutable $start, DateTimeImmutable $end): string
    {
        $diff = $start->diff($end, true);
        $values = array_filter([
            'year' => $diff->y, 'month' => $diff->m, 'day' => $diff->d,
            'hour' => $diff->h, 'minute' => $diff->i, 'second' => $diff->s,
        ]);
        // Show fractions only when the entire interval is shorter than one second.
        if (!$values && $diff->f > 0) {
            $micros = (int) $diff->format('%f');
            $values = $micros % 1000 ? ['microsecond' => $micros] : ['millisecond' => intdiv($micros, 1000)];
        }
        $parts = [];
        $space = $this->chinese() ? '' : ' ';
        foreach ($values ?: ['second' => 0] as $name => $value) {
            $parts[] = $value . $space . $this->lang[$name . ($value === 1 ? '' : 's')];
        }
        return implode($this->chinese() ? '' : ', ', $parts);
    }

    private function formats(): array
    {
        $default = 'j F, Y, g:i:s a';
        $configured = $this->workflow->getSetting('time_format', $default);
        if ($this->chinese() && $configured === $default) {
            return ['Y年n月j日 H:i:s'];
        }
        $formats = is_array($configured) ? $configured : explode('|', (string) $configured);
        $formats = array_map('trim', array_filter($formats, 'is_string'));
        return array_values(array_filter($formats)) ?: [$default];
    }

    private function formatDate(DateTimeImmutable $date, string $format): string
    {
        $locale = $this->workflow->getSetting('language');
        if ($locale === 'en_EN') {
            return $date->format($format);
        }
        $names = ['F' => 'MMMM', 'M' => 'MMM', 'l' => 'EEEE', 'D' => 'EEE', 'a' => 'a', 'A' => 'a'];
        return preg_replace_callback('/\\\\.|[a-zA-Z]/u', function ($match) use ($date, $locale, $names) {
            $token = $match[0];
            if (isset($names[$token]) && class_exists(\IntlDateFormatter::class)) {
                $label = \IntlDateFormatter::formatObject($date, $names[$token], $locale);
                if ($label !== false) {
                    return $label;
                }
            }
            $text = $date->format($token);
            return $token === 'F' ? ($this->lang[strtolower($text)] ?? $text) : $text;
        }, $format);
    }

    private function worldClock(DateTimeImmutable $instant): array
    {
        $format = $this->formats()[0];
        $zones = WorldClock::dashboardZones($this->zone, $this->workflow->getSetting('world_clocks'));
        return array_map(fn(DateTimeZone $zone) => $this->worldClockItem($instant, $zone, $format), $zones);
    }

    private function worldClockItem(DateTimeImmutable $instant, DateTimeZone $zone, string $format): array
    {
        $date = $instant->setTimezone($zone);
        return $this->dateItem($date, $format, WorldClock::label($date, $this->zone, $this->lang));
    }

    private function dateItem(DateTimeImmutable $date, string $format, string $subtitle): array
    {
        $value = $this->formatDate($date, $format);
        return [
            'title' => $value,
            'arg' => $value,
            'subtitle' => $subtitle,
            'mods' => [
                'cmd' => [
                    'valid' => true,
                    'arg' => $date->format('c'),
                    'subtitle' => $this->lang['iso_copy'],
                ],
            ],
        ];
    }

    private function output(DateTimeImmutable $date, string $query, ?DateTimeZone $targetZone): array
    {
        $source = preg_match('/ [+-]\d{1,4}$/D', $query) ? $date->format('P') : null;
        $date = $date->setTimezone($targetZone ?? $this->zone);
        $hint = $this->outputHint($date, $source, $targetZone);
        $formats = $this->formats();
        $items = [];
        foreach ($formats as $format) {
            $items[] = $this->dateItem($date, $format, $hint . sprintf($this->lang['format_subtitle'], $format));
        }
        $shown = $date->getTimezone()->getName();
        foreach (WorldClock::configuredZones($this->workflow->getSetting('world_clocks')) as $clockZone) {
            if ($clockZone->getName() !== $shown) {
                $items[] = $this->worldClockItem($date, $clockZone, $formats[0]);
            }
        }
        if ($date != $this->now) {
            $span = $this->span($this->now, $date);
            $value = sprintf($this->lang[$date < $this->now ? 'ago' : 'future'], $span);
            $items[] = ['title' => $value, 'arg' => $value, 'subtitle' => $this->lang['timespan']];
        }
        $stamp = (string) $date->getTimestamp();
        $items[] = ['title' => $stamp, 'arg' => $stamp, 'subtitle' => $this->lang['timestamp']];
        return $items;
    }

    private function outputHint(DateTimeImmutable $date, ?string $source, ?DateTimeZone $targetZone): string
    {
        if ($targetZone !== null) {
            $prefix = $source !== null && $targetZone->getName() !== $source ? "UTC$source → " : '';
            return $prefix . WorldClock::label($date, $this->zone, $this->lang) . ' · ';
        }
        // A trailing "-5" is also the beginning of "-5 days". Show how it was read.
        if ($source !== null) {
            $target = $date->format('P');
            return $source === $target ? "UTC$source · " : "UTC$source → UTC$target · ";
        }
        return '';
    }
}
