<?php

namespace Workflow\Tools;

use DateTimeImmutable;
use DateTimeZone;

/** City aliases, multi-timezone configuration and world-clock labels. */
class WorldClock
{
    public const ZONE_OFFSET = '[+-](?:[01]?\d|2[0-3])(?::?[0-5]\d)?';
    private const COLON_OFFSET = '[+-](?:[01]?\d|2[0-3]):[0-5]\d';

    private const DEFAULT_ZONES = [
        'UTC',
        'America/New_York',
        'America/Los_Angeles',
        'Europe/London',
        'Asia/Shanghai',
        'Asia/Tokyo',
    ];

    private const WORLD_KEYWORDS = [
        'world', 'world clock', 'clocks',
        'mundo', 'reloj mundial',
        'värld', 'världsklocka',
        '世界', '世界时钟', '世界時鐘', '全球',
    ];

    /** High-frequency city and single-zone region names mapped to canonical IANA identifiers. */
    private const CITIES = [
        // Americas
        'new york city' => 'America/New_York', 'new york' => 'America/New_York', 'nyc' => 'America/New_York',
        'nueva york' => 'America/New_York', 'boston' => 'America/New_York', 'miami' => 'America/New_York',
        'washington' => 'America/New_York', 'atlanta' => 'America/New_York', 'philadelphia' => 'America/New_York',
        '纽约' => 'America/New_York', '紐約' => 'America/New_York', '波士顿' => 'America/New_York',
        '波士頓' => 'America/New_York', '迈阿密' => 'America/New_York', '邁阿密' => 'America/New_York',
        '华盛顿' => 'America/New_York', '華盛頓' => 'America/New_York',
        'los angeles' => 'America/Los_Angeles', 'la' => 'America/Los_Angeles',
        'san francisco' => 'America/Los_Angeles', 'sf' => 'America/Los_Angeles',
        'seattle' => 'America/Los_Angeles', 'san jose' => 'America/Los_Angeles',
        'silicon valley' => 'America/Los_Angeles', 'las vegas' => 'America/Los_Angeles',
        '洛杉矶' => 'America/Los_Angeles', '洛杉磯' => 'America/Los_Angeles',
        '旧金山' => 'America/Los_Angeles', '舊金山' => 'America/Los_Angeles', '三藩市' => 'America/Los_Angeles',
        '西雅图' => 'America/Los_Angeles', '西雅圖' => 'America/Los_Angeles',
        '硅谷' => 'America/Los_Angeles', '矽谷' => 'America/Los_Angeles',
        'chicago' => 'America/Chicago', 'dallas' => 'America/Chicago',
        'houston' => 'America/Chicago', 'austin' => 'America/Chicago',
        '芝加哥' => 'America/Chicago', '达拉斯' => 'America/Chicago', '達拉斯' => 'America/Chicago',
        '休斯顿' => 'America/Chicago', '休士頓' => 'America/Chicago',
        '奥斯汀' => 'America/Chicago', '奧斯汀' => 'America/Chicago',
        'denver' => 'America/Denver', '丹佛' => 'America/Denver',
        'phoenix' => 'America/Phoenix', '凤凰城' => 'America/Phoenix', '鳳凰城' => 'America/Phoenix',
        'toronto' => 'America/Toronto', 'ottawa' => 'America/Toronto', 'montreal' => 'America/Toronto',
        '多伦多' => 'America/Toronto', '多倫多' => 'America/Toronto', '渥太华' => 'America/Toronto',
        '渥太華' => 'America/Toronto', '蒙特利尔' => 'America/Toronto', '蒙特婁' => 'America/Toronto',
        'vancouver' => 'America/Vancouver', '温哥华' => 'America/Vancouver', '溫哥華' => 'America/Vancouver',
        'mexico city' => 'America/Mexico_City', 'ciudad de méxico' => 'America/Mexico_City',
        'ciudad de mexico' => 'America/Mexico_City', 'cdmx' => 'America/Mexico_City',
        '墨西哥城' => 'America/Mexico_City',
        'sao paulo' => 'America/Sao_Paulo', 'são paulo' => 'America/Sao_Paulo',
        'rio de janeiro' => 'America/Sao_Paulo',
        '圣保罗' => 'America/Sao_Paulo', '聖保羅' => 'America/Sao_Paulo',
        '里约热内卢' => 'America/Sao_Paulo', '里約熱內盧' => 'America/Sao_Paulo',
        'buenos aires' => 'America/Argentina/Buenos_Aires',
        '布宜诺斯艾利斯' => 'America/Argentina/Buenos_Aires', '布宜諾斯艾利斯' => 'America/Argentina/Buenos_Aires',
        'honolulu' => 'Pacific/Honolulu', 'hawaii' => 'Pacific/Honolulu',
        '檀香山' => 'Pacific/Honolulu', '火奴鲁鲁' => 'Pacific/Honolulu',
        '火奴魯魯' => 'Pacific/Honolulu', '夏威夷' => 'Pacific/Honolulu',

        // Europe
        'london' => 'Europe/London', 'londres' => 'Europe/London', 'uk' => 'Europe/London',
        '伦敦' => 'Europe/London', '倫敦' => 'Europe/London', '英国' => 'Europe/London', '英國' => 'Europe/London',
        'dublin' => 'Europe/Dublin', '都柏林' => 'Europe/Dublin',
        'lisbon' => 'Europe/Lisbon', 'lisboa' => 'Europe/Lisbon', '里斯本' => 'Europe/Lisbon',
        'paris' => 'Europe/Paris', 'parís' => 'Europe/Paris',
        '巴黎' => 'Europe/Paris', '法国' => 'Europe/Paris', '法國' => 'Europe/Paris',
        'berlin' => 'Europe/Berlin', 'berlín' => 'Europe/Berlin', 'frankfurt' => 'Europe/Berlin',
        'munich' => 'Europe/Berlin', 'münchen' => 'Europe/Berlin',
        '柏林' => 'Europe/Berlin', '法兰克福' => 'Europe/Berlin', '法蘭克福' => 'Europe/Berlin',
        '慕尼黑' => 'Europe/Berlin', '德国' => 'Europe/Berlin', '德國' => 'Europe/Berlin',
        'amsterdam' => 'Europe/Amsterdam', '阿姆斯特丹' => 'Europe/Amsterdam',
        '荷兰' => 'Europe/Amsterdam', '荷蘭' => 'Europe/Amsterdam',
        'brussels' => 'Europe/Brussels', 'bruselas' => 'Europe/Brussels',
        '布鲁塞尔' => 'Europe/Brussels', '布魯塞爾' => 'Europe/Brussels',
        'zurich' => 'Europe/Zurich', 'zürich' => 'Europe/Zurich', 'geneva' => 'Europe/Zurich',
        '苏黎世' => 'Europe/Zurich', '蘇黎世' => 'Europe/Zurich',
        '日内瓦' => 'Europe/Zurich', '日內瓦' => 'Europe/Zurich', '瑞士' => 'Europe/Zurich',
        'madrid' => 'Europe/Madrid', 'barcelona' => 'Europe/Madrid',
        '马德里' => 'Europe/Madrid', '馬德里' => 'Europe/Madrid',
        '巴塞罗那' => 'Europe/Madrid', '巴塞隆納' => 'Europe/Madrid',
        'rome' => 'Europe/Rome', 'roma' => 'Europe/Rome', 'milan' => 'Europe/Rome', 'milano' => 'Europe/Rome',
        '罗马' => 'Europe/Rome', '羅馬' => 'Europe/Rome', '米兰' => 'Europe/Rome', '米蘭' => 'Europe/Rome',
        '意大利' => 'Europe/Rome', '義大利' => 'Europe/Rome',
        'vienna' => 'Europe/Vienna', 'viena' => 'Europe/Vienna', 'wien' => 'Europe/Vienna',
        '维也纳' => 'Europe/Vienna', '維也納' => 'Europe/Vienna',
        'prague' => 'Europe/Prague', 'praga' => 'Europe/Prague', '布拉格' => 'Europe/Prague',
        'warsaw' => 'Europe/Warsaw', 'varsovia' => 'Europe/Warsaw',
        '华沙' => 'Europe/Warsaw', '華沙' => 'Europe/Warsaw',
        'stockholm' => 'Europe/Stockholm', 'estocolmo' => 'Europe/Stockholm',
        'gothenburg' => 'Europe/Stockholm', 'göteborg' => 'Europe/Stockholm',
        '斯德哥尔摩' => 'Europe/Stockholm', '瑞典' => 'Europe/Stockholm',
        'copenhagen' => 'Europe/Copenhagen', 'köpenhamn' => 'Europe/Copenhagen',
        '哥本哈根' => 'Europe/Copenhagen',
        'oslo' => 'Europe/Oslo', '奥斯陆' => 'Europe/Oslo', '奧斯陸' => 'Europe/Oslo',
        'helsinki' => 'Europe/Helsinki', '赫尔辛基' => 'Europe/Helsinki', '赫爾辛基' => 'Europe/Helsinki',
        'athens' => 'Europe/Athens', 'atenas' => 'Europe/Athens', '雅典' => 'Europe/Athens',
        'kyiv' => 'Europe/Kyiv', 'kiev' => 'Europe/Kyiv', '基辅' => 'Europe/Kyiv', '基輔' => 'Europe/Kyiv',
        'moscow' => 'Europe/Moscow', 'moscú' => 'Europe/Moscow', 'moscu' => 'Europe/Moscow',
        '莫斯科' => 'Europe/Moscow',
        'istanbul' => 'Europe/Istanbul', 'estambul' => 'Europe/Istanbul',
        '伊斯坦布尔' => 'Europe/Istanbul', '伊斯坦堡' => 'Europe/Istanbul',

        // Middle East & Africa
        'dubai' => 'Asia/Dubai', 'dubái' => 'Asia/Dubai', 'abu dhabi' => 'Asia/Dubai',
        '迪拜' => 'Asia/Dubai', '杜拜' => 'Asia/Dubai', '阿布扎比' => 'Asia/Dubai', '阿布達比' => 'Asia/Dubai',
        'riyadh' => 'Asia/Riyadh', '利雅得' => 'Asia/Riyadh', '利雅德' => 'Asia/Riyadh',
        'jerusalem' => 'Asia/Jerusalem', 'tel aviv' => 'Asia/Jerusalem',
        '耶路撒冷' => 'Asia/Jerusalem', '特拉维夫' => 'Asia/Jerusalem', '特拉維夫' => 'Asia/Jerusalem',
        'cairo' => 'Africa/Cairo', 'el cairo' => 'Africa/Cairo',
        '开罗' => 'Africa/Cairo', '開羅' => 'Africa/Cairo',
        'johannesburg' => 'Africa/Johannesburg', 'cape town' => 'Africa/Johannesburg',
        '约翰内斯堡' => 'Africa/Johannesburg', '約翰尼斯堡' => 'Africa/Johannesburg',
        '开普敦' => 'Africa/Johannesburg', '開普敦' => 'Africa/Johannesburg',

        // Asia
        'mumbai' => 'Asia/Kolkata', 'new delhi' => 'Asia/Kolkata', 'delhi' => 'Asia/Kolkata',
        'bangalore' => 'Asia/Kolkata', 'bengaluru' => 'Asia/Kolkata', 'kolkata' => 'Asia/Kolkata',
        'india' => 'Asia/Kolkata', '孟买' => 'Asia/Kolkata', '孟買' => 'Asia/Kolkata',
        '新德里' => 'Asia/Kolkata', '德里' => 'Asia/Kolkata', '班加罗尔' => 'Asia/Kolkata',
        '班加羅爾' => 'Asia/Kolkata', '印度' => 'Asia/Kolkata',
        'bangkok' => 'Asia/Bangkok', '曼谷' => 'Asia/Bangkok', '泰国' => 'Asia/Bangkok', '泰國' => 'Asia/Bangkok',
        'ho chi minh' => 'Asia/Ho_Chi_Minh', 'saigon' => 'Asia/Ho_Chi_Minh', 'hanoi' => 'Asia/Ho_Chi_Minh',
        '胡志明市' => 'Asia/Ho_Chi_Minh', '河内' => 'Asia/Ho_Chi_Minh', '河內' => 'Asia/Ho_Chi_Minh',
        '越南' => 'Asia/Ho_Chi_Minh',
        'jakarta' => 'Asia/Jakarta', '雅加达' => 'Asia/Jakarta', '雅加達' => 'Asia/Jakarta',
        'singapore' => 'Asia/Singapore', 'singapur' => 'Asia/Singapore', '新加坡' => 'Asia/Singapore',
        'kuala lumpur' => 'Asia/Kuala_Lumpur', '吉隆坡' => 'Asia/Kuala_Lumpur',
        '马来西亚' => 'Asia/Kuala_Lumpur', '馬來西亞' => 'Asia/Kuala_Lumpur',
        'manila' => 'Asia/Manila', '马尼拉' => 'Asia/Manila', '馬尼拉' => 'Asia/Manila',
        '菲律宾' => 'Asia/Manila', '菲律賓' => 'Asia/Manila',
        'beijing' => 'Asia/Shanghai', 'shanghai' => 'Asia/Shanghai', 'shenzhen' => 'Asia/Shanghai',
        'guangzhou' => 'Asia/Shanghai', 'chengdu' => 'Asia/Shanghai', 'hangzhou' => 'Asia/Shanghai',
        'nanjing' => 'Asia/Shanghai', 'wuhan' => 'Asia/Shanghai', 'chongqing' => 'Asia/Shanghai',
        'pekín' => 'Asia/Shanghai', 'pekin' => 'Asia/Shanghai', 'china' => 'Asia/Shanghai',
        '北京' => 'Asia/Shanghai', '上海' => 'Asia/Shanghai', '深圳' => 'Asia/Shanghai',
        '广州' => 'Asia/Shanghai', '廣州' => 'Asia/Shanghai', '成都' => 'Asia/Shanghai',
        '杭州' => 'Asia/Shanghai', '南京' => 'Asia/Shanghai', '武汉' => 'Asia/Shanghai',
        '武漢' => 'Asia/Shanghai', '重庆' => 'Asia/Shanghai', '重慶' => 'Asia/Shanghai',
        '中国' => 'Asia/Shanghai', '中國' => 'Asia/Shanghai',
        'hong kong' => 'Asia/Hong_Kong', 'hk' => 'Asia/Hong_Kong', '香港' => 'Asia/Hong_Kong',
        'macau' => 'Asia/Macau', 'macao' => 'Asia/Macau', '澳门' => 'Asia/Macau', '澳門' => 'Asia/Macau',
        'taipei' => 'Asia/Taipei', 'kaohsiung' => 'Asia/Taipei', 'taiwan' => 'Asia/Taipei',
        '台北' => 'Asia/Taipei', '臺北' => 'Asia/Taipei', '高雄' => 'Asia/Taipei',
        '台湾' => 'Asia/Taipei', '台灣' => 'Asia/Taipei', '臺灣' => 'Asia/Taipei',
        'seoul' => 'Asia/Seoul', 'seúl' => 'Asia/Seoul', 'busan' => 'Asia/Seoul', 'korea' => 'Asia/Seoul',
        '首尔' => 'Asia/Seoul', '首爾' => 'Asia/Seoul', '釜山' => 'Asia/Seoul',
        '韩国' => 'Asia/Seoul', '韓國' => 'Asia/Seoul',
        'tokyo' => 'Asia/Tokyo', 'tokio' => 'Asia/Tokyo', 'osaka' => 'Asia/Tokyo',
        'kyoto' => 'Asia/Tokyo', 'japan' => 'Asia/Tokyo',
        '东京' => 'Asia/Tokyo', '東京' => 'Asia/Tokyo', '大阪' => 'Asia/Tokyo',
        '京都' => 'Asia/Tokyo', '日本' => 'Asia/Tokyo',

        // Oceania
        'sydney' => 'Australia/Sydney', 'sídney' => 'Australia/Sydney', 'sidney' => 'Australia/Sydney',
        '悉尼' => 'Australia/Sydney', '雪梨' => 'Australia/Sydney',
        'melbourne' => 'Australia/Melbourne', '墨尔本' => 'Australia/Melbourne', '墨爾本' => 'Australia/Melbourne',
        'brisbane' => 'Australia/Brisbane', '布里斯班' => 'Australia/Brisbane', '布里斯本' => 'Australia/Brisbane',
        'perth' => 'Australia/Perth', '珀斯' => 'Australia/Perth', '伯斯' => 'Australia/Perth',
        'auckland' => 'Pacific/Auckland', 'wellington' => 'Pacific/Auckland',
        '奥克兰' => 'Pacific/Auckland', '奧克蘭' => 'Pacific/Auckland',
        '惠灵顿' => 'Pacific/Auckland', '威靈頓' => 'Pacific/Auckland',
        '新西兰' => 'Pacific/Auckland', '紐西蘭' => 'Pacific/Auckland',
    ];

    /** @return array<string, string> Lowercase IANA names (including legacy BC names) to canonical spellings. */
    public static function ianaZones(): array
    {
        static $zones;
        if ($zones === null) {
            $names = DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC);
            $zones = array_combine(array_map('strtolower', $names), $names);
        }
        return $zones;
    }

    public static function isWorldQuery(string $query): bool
    {
        return in_array($query, self::WORLD_KEYWORDS, true);
    }

    /** @return array{string, ?DateTimeZone} Only consume a connector followed by a valid zone. */
    public static function splitTarget(string $query): array
    {
        $connectors = '(?<= )(?:to|in|as|en|a|till|i)(?= )|->|→|'
            . '换算成|換算成|换算为|換算為|转换成|轉換成|转换为|轉換為|换成|換成|转成|轉成|转为|轉為|转|轉';
        preg_match_all('~' . $connectors . '~u', $query, $matches, PREG_OFFSET_CAPTURE);
        foreach (array_reverse($matches[0]) as [$separator, $offset]) {
            $left = trim(substr($query, 0, $offset));
            $zone = self::resolveZone(substr($query, $offset + strlen($separator)));
            if ($left !== '' && $zone !== null) {
                return [$left, $zone];
            }
        }
        return [$query, null];
    }

    /** Replace city and region aliases with lowercase IANA identifiers before date translation. */
    public static function replaceAliases(string $text): string
    {
        [$hanPattern, $latinPattern] = self::aliasPatterns();
        if (preg_match('/\p{Han}/u', $text)) {
            $text = preg_replace_callback(
                $hanPattern,
                static fn($match) => ' ' . strtolower(self::CITIES[$match[0]]) . ' ',
                $text
            );
        }
        return preg_replace_callback(
            $latinPattern,
            static fn($match) => strtolower(self::CITIES[$match[0]]),
            $text
        );
    }

    /** Resolve a single city alias, IANA identifier or explicit UTC/GMT/±HH:MM offset. */
    public static function resolveZone(string $input): ?DateTimeZone
    {
        $clean = trim(preg_replace('/\s+/u', ' ', self::replaceAliases(\Alfred\cleanQuery($input))));
        if (preg_match('~^(?:gmt|utc) *(' . self::ZONE_OFFSET . ')$~D', $clean, $match)) {
            return new DateTimeZone($match[1]);
        }
        if (preg_match('/^' . self::COLON_OFFSET . '$/D', $clean)) {
            return new DateTimeZone($clean);
        }
        $zones = self::ianaZones();
        return isset($zones[$clean]) ? new DateTimeZone($zones[$clean]) : null;
    }

    /** @return DateTimeZone[] */
    public static function configuredZones(mixed $setting): array
    {
        $entries = is_array($setting) ? $setting : preg_split('/[,|，、;\n]+/u', (string) $setting);
        $zones = [];
        foreach ($entries as $entry) {
            $zone = is_string($entry) ? self::resolveZone($entry) : null;
            if ($zone !== null) {
                $zones[$zone->getName()] = $zone;
            }
        }
        return array_values($zones);
    }

    /** @return DateTimeZone[] */
    public static function dashboardZones(DateTimeZone $local, mixed $setting): array
    {
        $configured = self::configuredZones($setting);
        if ($configured) {
            return $configured;
        }
        $zones = [$local->getName() => $local];
        foreach (self::DEFAULT_ZONES as $name) {
            $zones[$name] ??= new DateTimeZone($name);
        }
        return array_values($zones);
    }

    public static function label(DateTimeImmutable $instant, DateTimeZone $local, array $lang): string
    {
        $minutes = intdiv($instant->getOffset() - $local->getOffset($instant), 60);
        $delta = $minutes === 0 ? $lang['same_time'] : sprintf($lang['vs_local'], self::offsetDelta($minutes));
        return self::zoneName($instant) . ' · ' . $delta;
    }

    private static function zoneName(DateTimeImmutable $instant): string
    {
        $name = $instant->getTimezone()->getName();
        $offset = 'UTC' . $instant->format('P');
        if (str_starts_with($name, '+') || str_starts_with($name, '-')) {
            return $offset;
        }
        if ($name === 'UTC') {
            return 'UTC';
        }
        return "$name ($offset)";
    }

    private static function offsetDelta(int $minutes): string
    {
        $sign = $minutes > 0 ? '+' : '-';
        $abs = abs($minutes);
        $hours = intdiv($abs, 60);
        $rem = $abs % 60;
        return $rem === 0 ? "{$sign}{$hours}h" : "{$sign}{$hours}h{$rem}m";
    }

    /** @return array{string, string} */
    private static function aliasPatterns(): array
    {
        static $patterns;
        if ($patterns !== null) {
            return $patterns;
        }
        $han = [];
        $latin = [];
        foreach (array_keys(self::CITIES) as $alias) {
            if (preg_match('/\p{Han}/u', $alias)) {
                $han[] = $alias;
                continue;
            }
            $latin[] = $alias;
        }
        $byLength = static fn($left, $right) => strlen($right) <=> strlen($left);
        usort($han, $byLength);
        usort($latin, $byLength);
        $quote = static fn($word) => preg_quote($word, '~');
        return $patterns = [
            '~' . implode('|', array_map($quote, $han)) . '~u',
            '~(?<![\p{L}/_-])(?:' . implode('|', array_map($quote, $latin)) . ')(?![\p{L}/_-])~u',
        ];
    }
}
