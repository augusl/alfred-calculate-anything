<?php

use Workflow\CalculateAnything;

require dirname(__DIR__) . '/autoload.php';

error_reporting(E_ALL);
set_error_handler(static function (int $severity, string $message, string $file, int $line) {
    if (error_reporting() & $severity) {
        throw new ErrorException($message, 0, $severity, $file, $line);
    }
    return false;
});

// No inherited API keys, Alfred data, local time zone or cached rates.
$root = sys_get_temp_dir() . '/calculate anything ' . bin2hex(random_bytes(6));
mkdir($root, 0700);
putenv("alfred_workflow_data=$root");
putenv('alfred_version=6.0.6');
putenv('alfred_debug=1');
putenv('timezone=UTC');
foreach (explode(' ', 'language decimals decimal_separator number_output_format time_zone time_format date_format world_clocks '
    . 'base_currency base_currencies fixer_source_api fixer_apikey coinmarket_apikey apikey_fixer apikey_coinmarket '
    . 'currency_decimals crypto_decimals currency_cache_hours cryptocurrency_cache_hours custom_cryptocurrencies currency_provider crypto_public_api '
    . 'datastorage_force_binary vat_value vat_percentage pixels_base base_pixels rerun') as $name) {
    putenv($name);
}
register_shutdown_function(static function () use ($root) {
    putenv("alfred_workflow_data=$root");
    Alfred\emptyCacheDirectory();
    if (is_dir("$root/cache")) {
        rmdir("$root/cache");
    }
    rmdir($root);
});

$checks = 0;
function same(mixed $expected, mixed $actual, string $case): void
{
    global $checks;
    $checks++;
    if ($actual !== $expected) {
        throw new RuntimeException("$case expected " . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
}

function runQuery(string $query, string $action = ''): array
{
    ob_start();
    try {
        include dirname(__DIR__) . '/process.php';
        $json = ob_get_contents();
    } finally {
        ob_end_clean();
    }
    $data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
    same(true, array_is_list($data['items']), "items for $query");
    foreach ($data['items'] as $item) {
        if (!is_string($item['title']) || $item['title'] === '') {
            throw new RuntimeException("Invalid title for $query");
        }
        foreach ([$item, ...array_values($item['mods'] ?? [])] as $result) {
            if (($result['valid'] ?? true) && !is_string($result['arg'] ?? null)) {
                throw new RuntimeException("Missing clipboard string for $query");
            }
        }
    }
    return $data;
}

function checkQueries(array $cases, string $action = ''): void
{
    foreach ($cases as $query => $title) {
        $item = runQuery((string) $query, $action)['items'][0] ?? null;
        same($title, $item['title'] ?? null, "$action $query");
    }
}

function invalid(string $query, string $action = ''): void
{
    $item = runQuery($query, $action)['items'][0];
    same(false, $item['valid'] ?? true, "invalid $action $query");
}

// These commands measure the literal argument, including decomposed Unicode and whitespace.
foreach ([
    ['hello, world', 12, 12], ['123', 3, 3], ['0', 1, 1], ['hello 你好', 12, 8],
    ['你好世界', 12, 4], ['你好, 世界', 14, 6], ['你好，世界', 15, 5],
    ['Ａ１＃', 9, 3], ['İ', 2, 1], ['é', 2, 1], ["e\u{0301}", 3, 2],
    ['😀', 4, 1], ['👍🏽', 8, 2], ['👩‍💻', 11, 3], ['🇨🇳', 8, 2],
    ['   ', 3, 3], [" A  B\tC\r\n ", 10, 10], [str_repeat('界', 1024), 3072, 1024],
] as [$text, $bytes, $points]) {
    foreach (['len' => $bytes, 'count' => $points] as $action => $length) {
        $item = ['title' => $text, 'subtitle' => (string) $length, 'arg' => (string) $length, 'valid' => true];
        same(['items' => [$item]], runQuery($text, $action), "$action literal text");
    }
}
same(['items' => []], runQuery('', 'len'), 'len without text');
same(['items' => []], runQuery('', 'count'), 'count without text');

checkQueries([
    '' => null, 'foo' => null, '1+1' => null, '1..2km m' => null, '1km to' => null,
    '100km to m' => '100,000 m', '100 kilometers in meters' => '100,000 m',
    '  .25KM   m  ' => '250 m', '0m to in' => '0 in', '1in in cm' => '2.54 cm',
    '100oz = kg' => '2.83495231 kg', '1m to nm' => '1,000,000,000 nm', '1pm m' => '0.000000000001 m',
    '1au km' => '149,597,870.7 km', '1ly km' => '9,460,730,472,580.8 km',
    '1km² to m2' => '1,000,000 m2', '1m^3 to l' => '1,000 l', '1 UK gallon to l' => '4.54609 l',
    '1pt to ml' => '473.176473 ml', '1kg to N' => '9.80665 N', '1nm to j' => '1 j',
    '36km/h to m/s' => '10 mps', '180deg rad' => '3.14159265 rad', '1bar to kpa' => '100 kpa',
    '1cal to j' => '4.184 j', '1kwh to j' => '3,600,000 j', '1kw to w' => '1,000 w',
    '-40°F to °C' => '-40 c', '0c k' => '273.15 k', '32f to c' => '0 c',
    '10 years to months' => '120 months', '1hr s' => '3,600 seconds', '1h to min' => '60 minutes',
    '100 + 16%' => '116', '0 + 16%' => '0', '10 - 100%' => '0', '120 minus 30%' => '84',
    '15% of 50' => '7.5', '0% of 50' => '0', '30 % 40' => '30 is 75% of 40',
    '40 as a % of 50' => '40 is 80% of 50', '20 is what % of 50' => '20 is 40% of 50',
    '0 % 50' => '0 is 0% of 50', '120 plus 10% trailing' => null,
    '100%%2' => null, '100%2%' => null, '100 + 10%%' => null, '15 % -50' => '15 is -30% of -50',
    '12px' => '0.75em', '2 rem to pt' => '24pt', '12pt to px' => '16px', '0px' => '0em',
    '-8px to em' => '-0.5em', '12px in em base 17px' => '0.70588235em',
    '12px base 20' => '0.6em', '12px in em base 20' => '0.6em', '12px in em base .5px' => '24em',
    '12px in em base 1,000px' => '0.012em', '12px base 1 000' => '0.012em',
    '1MB in KB' => '1,000 kB', '1MiB in KiB' => '1,024 KiB', '400MiB to kib' => '409,600 KiB',
    '2tb gb' => '2,000 GB', '1MiB MB' => '1.048576 MB', '0GB MB' => '0 MB',
    '1kB to bit' => '8,000 bit', '8 bits to b' => '1 B', '8bit to kb' => '0.001 kB',
    '1 YB to B' => '1,000,000,000,000,000,000,000,000 B', '1b yb' => '0.000000000000000000000001 YB',
    '400 + vat' => '464', '116 minus vat' => '100', '1btc to btc' => '1 BTC', '0usd usd' => '0 USD',
    '1btc to satoshis' => '100,000,000 sats', '1satoshi to btc' => '0.00000001 BTC',
    '1gb' => null, '1ft' => null, '1min' => null,
    '1 42' => null, '100 42' => null, '1 42 to 42' => '1 42', '1 42-coin to 42' => '1 42',
    '1 888' => null, '1 888 to @888-meme' => '1 888', '1 401JK to @401jk' => '1 401JK',
    '1 888 in 888' => '1 888', '1 888 as @888-meme' => '1 888', '1 401JK @401jk' => '1 401JK',
    '1 888 IN to @infinit' => '1,888 IN', '1 000 888 in 888' => '1,000 888', '1 888 USD to USD' => '1,888 USD',
    '1 888 USD' => '1,888 USD', '1 888usd to usd' => '1,888 USD', '1 234 567 USD to USD' => '1,234,567 USD',
    '1 1INCH to 1inch' => '1 1INCH', '1 0xBTC to 0xbtc' => '1 0xBTC',
    "100 Kc\u{030c} to CZK" => '100 CZK',
    '1vUSDC vusdc' => '1 vUSDC', '1ronin to ronin' => '1 RON (ronin)', '1RON to RON' => '1 RON',
    '1 @ronin to ronin' => '1 RON (ronin)', '1 @sats-ordinals to @sats-ordinals' => '1 SATS (sats-ordinals)',
    '1 solana to SOL' => '1 SOL', '1 steth to @steth' => '1 stETH', '1 usde to USDe' => '1 USDe',
    '1 usds to @usds' => '1 USDS', '1 @wrapped-solana to wrapped solana' => '1 SOL (wrapped-solana)',
    '1 @bitcoin to sats' => '100,000,000 sats', '1₿ to xbt' => '1 BTC',
    '1bitcoin cash to BCH' => '1 BCH', '1toncoin to gram' => '1 GRAM',
    '1matic to pol' => '1 POL', '1rndr to render' => '1 RENDER',
    '1₱ to PHP' => '1 PHP', '1₵ to GHS' => '1 GHS', '1HK$ to HKD' => '1 HKD', '1CN¥ to CNY' => '1 CNY',
    '1belarusian ruble to BYN' => '1 BYN', '1Sierra Leonean leone to SLE' => '1 SLE',
    '1 @made-up-asset to usd' => null,
    '1kg to kg' => '1 kg', '1mi/h to mph' => '1 mph',
]);
invalid('2kg to m');
invalid('1nanometer to J');
invalid('1hand to min');
invalid('2px base 0px');
invalid('2px base -1');
invalid('20 % 0');
invalid('2btc to usd');
invalid('1usd to eur');
invalid('', 'vat');
if (function_exists('bcmul')) {
    checkQueries([
        '1YB bit' => '8,000,000,000,000,000,000,000,000 bit',
        '1YB KiB' => '976,562,500,000,000,000,000 KiB',
        '10.5YB to B' => '10,500,000,000,000,000,000,000,000 B',
        '9007199254740993 b to bit' => '72,057,594,037,927,944 bit',
    ]);
}
same(true, isset(runQuery('-50000000000000000000000000000000000000tb to gb')['items'][0]['arg']), 'large data size');
same('75', runQuery('30 % 40')['items'][0]['mods']['cmd']['arg'], 'numeric percent');
same('5 ft, 6 in', runQuery('66in to ft')['items'][1]['title'], 'fraction units');
same('1 kg, 500 g', runQuery('1500g to kg')['items'][1]['title'], 'kilograms and grams');
same('8,333,333 ft, 4 in', runQuery('100000000 in to ft')['items'][1]['title'], 'whole inches at default precision');
same('-8,333,333 ft, 5 in', runQuery('-100000001 in to ft')['items'][1]['title'], 'negative mixed units');
same('9,460,730,472,580 km, 800 m', runQuery('1ly km')['items'][1]['title'], 'large fractional units');
same('0', (new CalculateAnything())->formatNumber('-0.00'), 'negative zero');
same('-0.5', (new CalculateAnything())->formatNumber('-0.50'), 'negative exact fraction');
putenv('decimals=2');
same(['6 ft'], array_column(runQuery('5.9999 ft to ft')['items'], 'title'), 'do not show 5 ft, 12 in');
same(['-6 ft'], array_column(runQuery('-5.9999 ft to ft')['items'], 'title'), 'negative carry');
same('8,333,333 ft, 4 in', runQuery('100000000 in to ft')['items'][1]['title'], 'rounded mixed units');
putenv('decimals');
putenv('pixels_base=1,000px');
checkQueries(['12px in em' => '0.012em', '12px in em base 20' => '0.6em']);
putenv('pixels_base=17,5');
checkQueries(['2rem in px' => '35px']);
putenv('pixels_base');
same(['64', '464', '344.82758621'], array_column(runQuery('of 400', 'vat')['items'], 'arg'), 'VAT breakdown');
putenv('vat_percentage=20');
checkQueries(['120-vat' => '100']);
putenv('vat_value=0');
checkQueries(['0' => 'VAT of 0 = 0', '25' => 'VAT of 25 = 0'], 'vat');
putenv('vat_value=7.5%');
checkQueries(['100+vat' => '107.5']);
putenv('vat_value=7,5%');
checkQueries(['100+vat' => '107.5']);
putenv('vat_value=.5');
checkQueries(['400' => 'VAT of 400 = 2', '1,000' => 'VAT of 1,000 = 5'], 'vat');
putenv('vat_value=1,000');
invalid('400', 'vat');
invalid('100+vat');
putenv('vat_value');
putenv('vat_percentage');
putenv('datastorage_force_binary=1');
checkQueries(['1mb kb' => '1,024 kB', '1kb bit' => '8,192 bit']);
putenv('datastorage_force_binary=0');
putenv('decimal_separator=comma');
putenv('vat_value=1.000');
invalid('400', 'vat');
putenv('vat_value=1,000');
checkQueries(['400' => 'VAT of 400 = 4'], 'vat');
putenv('vat_value');
putenv('pixels_base=1.000px');
checkQueries(['12px base 1.000px' => '0.012em', '12px base ,5' => '24em', '12px' => '0.012em']);
putenv('pixels_base=20px');
checkQueries(['1.234,5 km m' => '1,234,500 m', '1,5gb mb' => '1,500 MB', '1,5rem px' => '30px',
    '100+12,5%' => '112.5', '1,5+vat' => '1.74', ',5km m' => '500 m']);
putenv('decimal_separator=dot');
putenv('number_output_format=dot_comma');
$locale = runQuery('1,234.56m to m')['items'][0];
same('1.234,56', $locale['arg'], 'grouped copy');
same('1234.56', $locale['mods']['cmd']['arg'], 'plain copy');
same('1.234,56 m', $locale['mods']['alt']['arg'], 'unit copy');
putenv('number_output_format=space_comma');
checkQueries(['1 234.5 mb kb' => '1 234 500 kB']);
putenv('number_output_format');
putenv('pixels_base');

putenv('date_format=Y-m-d H:i:s|Y');
checkQueries([
    '0' => '1970-01-01 00:00:00', '-1' => '1969-12-31 23:59:59',
    '1577836800' => '2020-01-01 00:00:00', '1577836800000' => '2020-01-01 00:00:00',
    '946684800000' => '2000-01-01 00:00:00',
    '2024-02-29' => '2024-02-29 00:00:00', 'start of 2021' => '2021-01-01 00:00:00',
    'end of 2021' => '2021-12-31 23:59:59', '2024-03-01 + 3 workdays' => '2024-03-06 00:00:00',
    '2024-03-01 + 3 working days' => '2024-03-06 00:00:00', '2024-03-05 - 3 workdays' => '2024-02-29 00:00:00',
    '2024-01-31 + 1 month' => '2024-02-29 00:00:00', '2024-03-31 - 1 month' => '2024-02-29 00:00:00',
    '2024-02-29 23:59:59 plus 1 year' => '2025-02-28 23:59:59', '2024-03-01 - 13 months' => '2023-02-01 00:00:00',
    '2024-01-31 + 1 month + 1 day' => '2024-03-01 00:00:00', '2024-02-29 + 1 year + 1 day' => '2025-03-01 00:00:00',
    '2024-03-01-1 day' => '2024-02-29 00:00:00',
    '2024-03 + 3 hours' => '2024-03-01 03:00:00', '2024-03-01 12:00-1 hour' => '2024-03-01 11:00:00',
    '31/03/2024-1 month' => '2024-02-29 00:00:00', '31-03-2024-1 month' => '2024-02-29 00:00:00',
    '31 March 2024-1 month' => '2024-02-29 00:00:00', '31/03/2024 1200-1 hour' => '2024-03-31 11:00:00',
    '2024-03-31T12:00:00+0800-1 month' => '2024-02-29 04:00:00',
    '2024-03-31 12:00 GMT+0800-1 hour' => '2024-03-31 03:00:00', '2024-03-31 1200-1 hour' => '2024-03-31 11:00:00',
    '1577836800-1 hour' => '2019-12-31 23:00:00', '1577836800000-1 hour' => '2019-12-31 23:00:00',
    '2024 - 1 hour' => '1969-12-31 23:33:44',
    '12 - 31 days' => '1969-12-01 00:00:12', '0-1 day' => '1969-12-31 00:00:00',
    '99-1 day' => '1969-12-31 00:01:39', '12-40 days' => '1969-11-22 00:00:12',
    '2024-03-01 +1 fortnight' => '2024-03-15 00:00:00', '2024-03-01 -1 fortnight' => '2024-02-16 00:00:00',
    '2024-03-01 - 2 fortnights' => '2024-02-02 00:00:00', '2024-01-25 +1 month +1 fortnight' => '2024-03-10 00:00:00',
    '2024-01-30 23:59 +1 month +2 mins' => '2024-03-01 00:01:00', '2024-03-01 - 1 min' => '2024-02-29 23:59:00',
    '2024-03-01 +999 ms +1000 usecs' => '2024-03-01 00:00:01',
    '2024-03-01 +15 mins UTC' => '2024-03-01 00:15:00', '2024-03-01 UTC +15 mins' => '2024-03-01 00:15:00',
    '2024-03-01 12:00 +2 monday' => '2024-03-11 12:00:00', '2024-03-01 12:00 -1 friday' => '2024-02-23 12:00:00',
    '2024-03-01 12:00 +1 friday' => '2024-03-01 12:00:00', '2024-03-01 12:00 - 1 fri' => '2024-02-23 12:00:00',
    '2024-03-01 12:00 +2 mon America/New_York' => '2024-03-11 16:00:00',
    '2024-01-31 +1 month +2 mondays' => '2024-03-11 00:00:00',
    '2024-03-01 Friday' => '2024-03-01 00:00:00',
    '31-03-2024 Sunday' => '2024-03-31 00:00:00',
    '2024-03 Mon' => '2024-03-04 00:00:00',
    'UTC 2024-03 Mon' => '2024-03-04 00:00:00',
    '2024-03-01 UTC +2 monday 09:00' => '2024-03-11 09:00:00',
    '2024-03-01 09:00+0800 Monday' => '2024-03-04 01:00:00',
    '2024-03-01T09:00:15+08:00 Mon' => '2024-03-04 01:00:15',
    '2024-03-01 09:00 GMT+8 Monday' => '2024-03-04 01:00:00',
    '2024-03-01T09:00:00Z Monday' => '2024-03-04 09:00:00',
    '2024-03-01 12:00 last Monday' => '2024-02-26 12:00:00',
    '2024-03-01 12:00 this Monday' => '2024-03-04 12:00:00',
    '2024-03-01 9am next Friday' => '2024-03-08 09:00:00',
    '2024-03-01 1200 GMT+8 Monday' => '2024-03-04 04:00:00',
    '2024-03-01 1200 seconds' => '2024-03-01 00:20:00',
    '2024-03-01 1000 days' => '2026-11-26 00:00:00',
    '2024-03-01 09:00 second Monday of next month' => '2024-04-08 09:00:00',
    '2024-03-01 3pm next Mon America/New_York' => '2024-03-04 20:00:00',
    '2024-03-08 3pm next Mon America/New_York' => '2024-03-11 19:00:00',
    '31/03/2024 0930 Mon' => '2024-04-01 09:30:00',
    '1 March 2024 Monday' => '2024-03-04 00:00:00',
    '2024-03-01 +100 Monday' => '2026-01-26 00:00:00',
    '2024-03-01 -100 Mon' => '2022-04-04 00:00:00',
    '2024-03-01 +100 Mondays' => '2026-01-26 00:00:00',
    '2024-03-01 +0100 Monday' => '2024-03-03 23:00:00',
    '2024-03-01 UTC+100 Monday' => '2024-03-03 23:00:00',
    '2024-03-01 09:00 +530 Monday' => '2024-03-04 03:30:00',
    '2024-03-01 +530 Mon 09:00' => '2024-03-04 03:30:00',
    '2024-03-01 09:00 +100 Mondays' => '2026-01-26 09:00:00',
    '2024-03-01 09:00 + 100 Mon' => '2026-01-26 09:00:00',
    '2024-03-01 +1 month 12:00+2 monday' => '2024-04-08 12:00:00',
    '2024-03-01 +1 month 12:00 +2 monday' => '2024-04-08 12:00:00',
    '2024-03-01 +1 month 12:00-1 fri' => '2024-03-29 12:00:00',
    '2024-03-01 +1 month 1200-1 fri' => '2024-03-29 12:00:00',
    '2024-03-01 +1 month 12:00:15.123-1 friday' => '2024-03-29 12:00:15',
    '2024-03-01 +1 month 12:00+2 mondays UTC-5' => '2024-04-08 17:00:00',
    '2024-03-10 01:59:59 America/New_York +1 sec' => '2024-03-10 07:00:00',
    '2024-11-03 00:59:59 +3601 secs America/New_York' => '2024-11-03 06:00:00',
    '2024-11-03 00:59:59 +3601000 ms America/New_York' => '2024-11-03 06:00:00',
    '2024-03-10 03:00:00 -1 usec America/New_York' => '2024-03-10 06:59:59',
    '2024-03-01 12:00 +1 fortnight America/New_York' => '2024-03-15 16:00:00',
    'start of 2024 +0800' => '2023-12-31 16:00:00', '2024-03-01 -5' => '2024-03-01 05:00:00',
    '2024-01-31 + 1 month + 1 month' => '2024-03-29 00:00:00', '2024-03-01 - 3 days + 1 day' => '2024-02-28 00:00:00',
    '2024-03-31 - 1 month - 1 day' => '2024-02-28 00:00:00', '2024-01-30 + 1 day + 1 month' => '2024-02-29 00:00:00',
    '2024-01-31 plus 1 month plus 2 workdays' => '2024-03-04 00:00:00', '2024-03-02 + 0 workdays' => '2024-03-02 00:00:00',
    '2024-01-31 23:59:59 + 1 month + 1 second' => '2024-03-01 00:00:00',
    '2024-01-31 + 1 month 09:00' => '2024-02-29 09:00:00', '2024-03-31 - 1 month 09:00' => '2024-02-29 09:00:00',
    '2024-01-31 + 1 month + 1 day 09:00' => '2024-03-01 09:00:00', '2024-02-29 + 1 year 3pm' => '2025-02-28 15:00:00',
    '2024-01-31 + 1 month 23:45:30 + 30 minutes' => '2024-03-01 00:15:30',
    '2024-01-31 + 1 month 09:00 +08:00' => '2024-02-29 01:00:00',
    '2024-01-31 + 1 month 09:00 GMT+8' => '2024-02-29 01:00:00',
    '2024-01-31 GMT+08:00 09:00 + 1 month' => '2024-02-29 01:00:00',
    '2024-02-29 23:00 gmt-5' => '2024-03-01 04:00:00',
    '2024-03-01 00:30 UTC+0530' => '2024-02-29 19:00:00',
    '2024-03-01 09:00 GMT-04:30' => '2024-03-01 13:30:00',
    '2024-03-01 09:00GMT+8' => '2024-03-01 01:00:00',
    '2024-03-01 GMT+0' => '2024-03-01 00:00:00', '2024-03-01 GMT-0' => '2024-03-01 00:00:00',
    '2024-03-01 09:00 GMT + 8 hours' => '2024-03-01 17:00:00',
    '2024-03-01 15:00 +23:59' => '2024-02-29 15:01:00', '2024-03-01 15:00 -23:59' => '2024-03-02 14:59:00',
    '2024-03-01 15:00 +159' => '2024-03-01 13:01:00', '2024-03-01T15:00:00-030' => '2024-03-01 15:30:00',
    '2024-07-01 12:00 US/Eastern' => '2024-07-01 16:00:00', '2024-07-01 12:00 Etc/GMT+8' => '2024-07-01 20:00:00',
    'start of 2024 GMT+8' => '2023-12-31 16:00:00', 'end of 2024 -04:30' => '2025-01-01 04:29:59',
    '2024-03-01 15:00 +25 hours' => '2024-03-02 16:00:00',
    '2024-03-09 12:00 America/New_York + 1 day' => '2024-03-10 16:00:00',
    '2024-03-09 12:00 America/New_York + 24 hours' => '2024-03-10 17:00:00',
    '2024-11-02 12:00 America/New_York + 1 day' => '2024-11-03 17:00:00',
    '2024-11-02 12:00 America/New_York + 24 hours' => '2024-11-03 16:00:00',
    '2024-01-31 + 1 month 09:00 - 2024-03-01 09:00' => '1 day',
    '2024-03-01 - 2024-03-04 - 1 day' => '2 days', '0 + 1 week - 30 minutes' => '1970-01-07 23:30:00',
    '31/12/2021 18:00:00' => '2021-12-31 18:00:00', '12/31/2021 18:00:00' => '2021-12-31 18:00:00',
    '25 December, 2021 - 31 December, 2021' => '6 days', 'day until today' => '0 days',
    'days until tomorrow' => '1 day', '2021-01-01 - 2021-01-01' => '0 seconds',
    '2024-03-01 UTC - 2024-03-02 GMT+8' => '16 hours',
], 'time');
// A weekday and its clock must give the same clipboard value in either order.
foreach (['1200' => '12:00:00', '0930' => '09:30:00', '3pm' => '15:00:00', '3 pm' => '15:00:00',
    '12:00' => '12:00:00', '12:00:15' => '12:00:15', '00:00' => '00:00:00'] as $clock => $time) {
    $expected = "2024-03-04 $time";
    foreach (['Monday', 'next Mon'] as $day) {
        foreach (["$clock $day", "$day $clock"] as $phrase) {
            $items = runQuery("2024-03-01 $phrase", 'time')['items'];
            same($expected, $items[0]['arg'], $phrase);
            same((string) strtotime("$expected UTC"), $items[3]['arg'], "timestamp for $phrase");
        }
    }
}
// March 1 is Friday. The following Monday at 09:00 must use the entire zone token.
foreach (['GMT+8' => '01:00', 'UTC+0800' => '01:00', 'UTC+0530' => '03:30', 'UTC-5' => '14:00',
    'Etc/GMT+8' => '17:00', 'Etc/GMT-5' => '04:00', 'UTC+08:00' => '01:00', 'GMT-04:30' => '13:30',
    'America/New_York' => '14:00', '+0800' => '01:00'] as $zone => $clock) {
    $expected = "2024-03-04 $clock:00";
    foreach (["2024-03-01 $zone Monday 09:00", "2024-03-01 Mon 09:00 $zone"] as $query) {
        $items = runQuery($query, 'time')['items'];
        same($expected, $items[0]['arg'], $query);
        same((string) strtotime("$expected UTC"), $items[3]['arg'], "timestamp for $query");
    }
}
same('2020', runQuery('1577836800', 'time')['items'][1]['title'], 'second date format');
same('3 days ago', runQuery('now minus 3 days', 'time')['items'][2]['arg'], 'relative subtraction');
same('in 15 days', runQuery('+15 days', 'time')['items'][2]['arg'], 'relative addition');
putenv('timezone=Asia/Shanghai');
foreach (['2024-03-01 +15' => '+15:00', '2024-03-01 -15' => '-15:00', '2024-03-01 +2024' => '+20:24',
    '2024-03-01 -5' => '-05:00', 'today -5' => '-05:00', 'now +15' => '+15:00'] as $query => $source) {
    $item = runQuery($query, 'time')['items'][0];
    same("UTC$source → UTC+08:00 · Format Y-m-d H:i:s", $item['subtitle'], $query);
}
same('UTC+08:00 · Format Y-m-d H:i:s', runQuery('2024-03-01 +8', 'time')['items'][0]['subtitle'], 'same zone');
same('Format Y-m-d H:i:s', runQuery('2024-03-01 +15 days', 'time')['items'][0]['subtitle'], 'completed duration');
putenv('timezone=UTC');
same('in 1 millisecond', runQuery('+1 ms', 'time')['items'][2]['arg'], 'short duration');
same('249 microseconds ago', runQuery('-249 usec', 'time')['items'][2]['arg'], 'short negative duration');
foreach (['+1 fortnight' => 1209600, '-1 fortnight' => -1209600, '+2 fortnights' => 2419200,
    '+1 min' => 60, '+15 mins' => 900, '+24 mins' => 1440, '+1mins' => 60, '+ 1 min' => 60,
    '+1 sec' => 1, '-2 secs' => -2, 'now - 1 min +2 secs' => -58, '+1 hr' => 3600, '-2 hrs' => -7200] as $query => $seconds) {
    same((string) $seconds, runQuery("seconds until $query", 'time')['items'][0]['arg'], $query);
}
foreach (['+1', '+5', '+15', '+2024', '12-31 days', '31-12 hours', '3-1 days', '01-02 hours', '12-31 mins'] as $query) {
    invalid($query, 'time');
}
putenv('date_format=Y-m-d H:i:s.u');
checkQueries(['1577836800123' => '2020-01-01 00:00:00.123000', '-1577836800123' => '1920-01-01 23:59:59.877000',
    '2024-03-01T09:00:15.123456Z next Mon' => '2024-03-04 09:00:15.123456',
    '2024-03-01 - 1 ms' => '2024-02-29 23:59:59.999000', '2024-03-01 +249 usecs' => '2024-03-01 00:00:00.000249'], 'time');
putenv('date_format=Y-m-d H:i:s|Y');
foreach (['milliseconds until +500 ms' => '500', 'ms until -901 ms' => '-901', 'microseconds until +1 usec' => '1',
    'seconds until +500 ms' => '0', 'seconds until -901 ms' => '0', 'minutes until +59999 ms' => '0'] as $query => $expected) {
    $timer = new Workflow\Tools\Time(new CalculateAnything(), $query);
    same($expected, $timer->processQuery(new DateTimeImmutable('2024-03-01T00:00:00.900Z'))[0]['arg'], $query);
}
invalid('2023-02-29', 'time');
foreach (['2024-3', '2024-03', '2024-3-1', '2024-3-01', '2024-03-1', '2024-03-01'] as $date) {
    foreach (['hours', 'days', 'weekday', 'working days'] as $unit) {
        invalid("$date $unit", 'time');
    }
}
invalid('UTC 2024-3 hours', 'time');
invalid('12:00 2024-03-01 hours', 'time');
invalid('2024-123 hours', 'time');
invalid('invalid date', 'time');
invalid('days until invalid date', 'time');
invalid('hours until -9223372036854775808', 'time');
invalid('microseconds until 9223372036854775807', 'time');
invalid('9223372036854775807 + 1 month', 'time');
invalid('-9223372036854775808 - 1 month', 'time');
invalid('2023-02-29 + 1 month + 1 day', 'time');
invalid('2024-01-31 + 1 month 25:62', 'time');
invalid('2024-01-31 + 1 month 09:00 10:00', 'time');
invalid('2024-01-31 + 1 month 09:00 UTC America/New_York', 'time');
invalid('2024-03-01 09:00 GMT+8 America/New_York', 'time');
invalid('2024-03-01 09:00 GMT+8 UTC-5', 'time');
invalid('2024-03-01 09:00 GMT+25', 'time');
invalid('2024-03-01 09:00 GMT+08:60', 'time');
invalid('2024-03-01 GMT+25 Monday 09:00', 'time');
invalid('2024-03-01 UTC+0860 Monday 09:00', 'time');
invalid('2024-03-01 +0860 Monday 09:00', 'time');
invalid('2024-03-01 09:00+2400 Mon', 'time');
invalid('2024-03-01 GMT+8 Monday 09:00 America/New_York', 'time');
invalid('2024-03-01 America/New_York GMT+8 Monday 09:00', 'time');
invalid('2024-03-01 GMT+8 UTC-5 Monday 09:00', 'time');
invalid('2024-03-01 25:00 next Monday', 'time');
invalid('2024-03-01 2460 Monday', 'time');
invalid('2024-03-01 23:60 Monday', 'time');
invalid('2024-03-01 1200 Monday 1200', 'time');
invalid('2024-03-01 09:00 Monday 12:00', 'time');
invalid('2024-03-01T09:00:00Z Monday GMT+8', 'time');
foreach (['+24:00', '-24:00', '+2400', '+25', '-99', '+08:60', '+060', '-180'] as $offset) {
    invalid("2024-03-01 15:00 $offset", 'time');
    invalid("2024-03-01T15:00:00$offset", 'time');
}
invalid('now +24:00', 'time');
invalid('now UTC America/New_York', 'time');
invalid('now +08:00 Asia/Singapore', 'time');
invalid('2024-03-01T15:00:00Z US/Eastern', 'time');
invalid('2024-01-31 + 1 month 09:00 Invalid/Zone', 'time');
invalid('2024-01-01 + 99999999999999 seconds', 'time');
invalid('9223372036854775807 + 1 day', 'time');
putenv('timezone=Asia/Singapore');
checkQueries(['0' => '1970-01-01 07:30:00', '1577836800' => '2020-01-01 08:00:00'], 'time');
checkQueries(['2024-01-31 + 1 month UTC' => '2024-02-29 08:00:00',
    '2024-01-31 + 1 month America/New_York 09:00' => '2024-02-29 22:00:00',
    '2024-01-31 america/new_york + 1 month 09:00' => '2024-02-29 22:00:00',
    '2024-01-31 + 1 month 09:00 America/New_York' => '2024-02-29 22:00:00'], 'time');
checkQueries([
    'seconds until now UTC' => '0 seconds', 'hours until now America/New_York' => '0 hours',
    'now - now America/New_York' => '0 seconds', 'now - UTC' => '0 seconds',
    'seconds until now - 1 hour UTC' => '-3600 seconds', 'seconds until +1 day GMT-5' => '86400 seconds',
], 'time');
putenv('date_format=Y-m-d H:i:s P');
foreach (['UTC' => 'UTC', 'America/New_York' => 'America/New_York', 'GMT+8' => '+08:00', 'Etc/GMT+8' => '-08:00',
    'UTC+0530' => '+05:30', '+08:00' => '+08:00', '-04:30' => '-04:30',
    'PST' => '-08:00', 'jSt' => '+09:00', 'PDT' => '-07:00', 'EDT' => '-04:00', 'CEST' => '+02:00',
    'now PST' => 'Asia/Singapore', 'PST now' => 'Asia/Singapore', '+0 hour JST' => 'Asia/Singapore',
    'now UTC' => 'Asia/Singapore', 'UTC now' => 'Asia/Singapore', 'now -05:00' => 'Asia/Singapore',
    'now America/New_York' => 'Asia/Singapore', 'now EST' => 'Asia/Singapore'] as $query => $display) {
    $before = time();
    $items = runQuery($query, 'time')['items'];
    same(2, count($items), "clock without a time span for $query");
    $stamp = (int) $items[1]['arg'];
    same(true, $before <= $stamp && $stamp <= time(), "current timestamp for $query");
    $clock = (new DateTimeImmutable("@$stamp"))->setTimezone(new DateTimeZone($display));
    same($clock->format('Y-m-d H:i:s P'), $items[0]['arg'], "display zone for $query");
}
// World clock city aliases, target zone conversions, dashboard and multi-zone rows.
foreach (['tokyo' => 'Asia/Tokyo', 'nyc' => 'America/New_York', 'new york' => 'America/New_York',
    'sf' => 'America/Los_Angeles', 'london' => 'Europe/London', 'sydney' => 'Australia/Sydney',
    'mumbai' => 'Asia/Kolkata', 'dubai' => 'Asia/Dubai', 'paris' => 'Europe/Paris'] as $city => $zone) {
    $items = runQuery($city, 'time')['items'];
    same(2, count($items), "city clock items for $city");
    $stamp = (int) $items[1]['arg'];
    $expected = (new DateTimeImmutable("@$stamp"))->setTimezone(new DateTimeZone($zone));
    same($expected->format('Y-m-d H:i:s P'), $items[0]['arg'], "city clock for $city");
    same(true, str_contains($items[0]['subtitle'], $zone), "city subtitle for $city");
}
putenv('date_format=Y-m-d H:i:s');
putenv('timezone=Asia/Shanghai');
foreach (['zh_CN' => '纽约2024年3月1日下午3点转东京', 'zh_TW' => '紐約2024年3月1日下午3點轉東京'] as $locale => $query) {
    putenv("language=$locale");
    $result = runQuery($query, 'time')['items'];
    same('2024-03-02 05:00:00', $result[0]['arg'], "city before date in $locale");
    same('2024-03-02T05:00:00+09:00', $result[0]['mods']['cmd']['arg'], "target ISO copy in $locale");
    same('1709323200', end($result)['arg'], "city-first timestamp in $locale");
    invalid('新加坡2024年2月30日转伦敦', 'time');
    invalid('纽约2024年3月10日凌晨2点半转东京', 'time');
}
putenv('language');
checkQueries([
    '2024-03-01 12:00 nyc' => '2024-03-02 01:00:00',
    '2024-03-01 12:00 to tokyo' => '2024-03-01 13:00:00',
    '2024-03-01 12:00 in nyc' => '2024-02-29 23:00:00',
    '2024-03-01 12:00 nyc to tokyo' => '2024-03-02 02:00:00',
    '2024-03-01 12:00 london -> sydney' => '2024-03-01 23:00:00',
    '2024-03-01 12:00 → GMT+9' => '2024-03-01 13:00:00',
    '2024-03-01 12:00 to UTC+5' => '2024-03-01 09:00:00',
    '2024-03-01 12:00 to +05:30' => '2024-03-01 09:30:00',
    '2024-03-01 12:00 to +5:30' => '2024-03-01 09:30:00',
    '2024-03-01 12:00 to UTC+0530' => '2024-03-01 09:30:00',
    '2024-03-01 12:00 to UTC+1400' => '2024-03-01 18:00:00',
    '2024-03-01 12:00 to +20:24' => '2024-03-02 00:24:00',
    '2024-03-01 -5 to tokyo' => '2024-03-01 14:00:00',
    '1577836800 to tokyo' => '2020-01-01 09:00:00',
    '2024-03-01 12:00 + 2 hours to london' => '2024-03-01 06:00:00',
    '2024-03-01 12:00 nyc - 2024-03-01 12:00 tokyo' => '14 hours',
    '2024-03-10 01:30 nyc + 1 hour to UTC' => '2024-03-10 07:30:00',
    '2024-03-10 03:30 nyc to UTC' => '2024-03-10 07:30:00',
    '2024-03-10 02:30 -05:00 to UTC' => '2024-03-10 07:30:00',
    '2024-11-03 01:30 -04:00 to UTC' => '2024-11-03 05:30:00',
    '2024-11-03 01:30 -05:00 to UTC' => '2024-11-03 06:30:00',
], 'time');
foreach (['to +5', 'in +1', '转 -5', 'to +001', 'to -001', 'to +100', 'to +530', 'to +0530', 'to +1400',
    'to +2024', 'to -1401', 'to +0860', 'to +2400'] as $target) {
    invalid("2024-03-01 $target", 'time');
}
foreach (['2024-03-10 02:30 nyc to UTC', '2024-03-31 01:15 london', '2024-10-06 02:15 Australia/Lord_Howe'] as $gap) {
    invalid($gap, 'time');
}
same('Asia/Tokyo (UTC+09:00) · +1h vs local · Format Y-m-d H:i:s', runQuery('2024-03-01 12:00 nyc to tokyo', 'time')['items'][0]['subtitle'], 'target compared to local zone');
same('UTC-05:00 → Asia/Tokyo (UTC+09:00) · +1h vs local · Format Y-m-d H:i:s', runQuery('2024-03-01 -5 to tokyo', 'time')['items'][0]['subtitle'], 'shorthand offset preserved with target zone');
same('UTC-05:00 → UTC · -8h vs local · Format Y-m-d H:i:s', runQuery('2024-03-01 -5 to UTC', 'time')['items'][0]['subtitle'], 'shorthand offset preserved with UTC target');
same('UTC-05:00 · -13h vs local · Format Y-m-d H:i:s', runQuery('2024-03-01 -5 to -05:00', 'time')['items'][0]['subtitle'], 'matching fixed offset omits duplicate arrow');
same('Asia/Kolkata (UTC+05:30) · -2h30m vs local · Format Y-m-d H:i:s', runQuery('2024-03-01 12:00 to mumbai', 'time')['items'][0]['subtitle'], 'half-hour offset delta');
same('Asia/Kathmandu (UTC+05:45) · -2h15m vs local · Format Y-m-d H:i:s', runQuery('2024-03-01 12:00 to Asia/Kathmandu', 'time')['items'][0]['subtitle'], 'quarter-hour offset delta');
same('Asia/Shanghai (UTC+08:00) · Same time · Format Y-m-d H:i:s', runQuery('2024-03-01 12:00 to beijing', 'time')['items'][0]['subtitle'], 'same-zone delta');
$worldDefault = runQuery('world', 'time')['items'];
same(6, count($worldDefault), 'default world clock deduplicates local zone');
same(true, str_starts_with($worldDefault[0]['subtitle'], 'Asia/Shanghai (UTC+08:00) · Same time'), 'local zone first in default dashboard');
putenv('world_clocks=New York, 东京, Asia/Shanghai, Invalid/Zone, Tokyo');
$worldCustom = runQuery('world', 'time')['items'];
same(3, count($worldCustom), 'configured world clocks resolve aliases, deduplicate and skip invalid');
same(true, str_starts_with($worldCustom[0]['subtitle'], 'America/New_York'), 'first custom world clock');
same(true, str_starts_with($worldCustom[1]['subtitle'], 'Asia/Tokyo'), 'second custom world clock');
same(true, str_starts_with($worldCustom[2]['subtitle'], 'Asia/Shanghai'), 'third custom world clock');
$multi = runQuery('2024-03-01 12:00', 'time')['items'];
same('2024-03-01 12:00:00', $multi[0]['arg'], 'primary display time');
same('2024-02-29 23:00:00', $multi[1]['arg'], 'appended NY world clock');
same('2024-02-29T23:00:00-05:00', $multi[1]['mods']['cmd']['arg'], 'ISO 8601 cmd copy on world clock');
same('2024-03-01 13:00:00', $multi[2]['arg'], 'appended Tokyo world clock');
same('1709265600', $multi[4]['arg'], 'timestamp preserved after world clocks and timespan');
putenv('date_format= | H:i || Y-m-d');
$dashboard = runQuery('world', 'time')['items'];
same(3, count($dashboard), 'empty first format on dashboard');
same($dashboard[0]['title'], substr($dashboard[0]['mods']['cmd']['arg'], 11, 5), 'use first non-empty clock format');
$multi = runQuery('2024-03-01 12:00', 'time')['items'];
same(['12:00', '2024-03-01', '23:00', '13:00'], array_column(array_slice($multi, 0, 4), 'arg'), 'skip empty formats');
putenv('date_format=Y-m-d H:i:s');
putenv('world_clocks=Not/AZone');
same(6, count(runQuery('world', 'time')['items']), 'invalid-only world_clocks falls back to defaults');
putenv('world_clocks');
putenv('language=zh_CN');
foreach (['新加坡' => 'Asia/Singapore', '芝加哥' => 'America/Chicago', '日本' => 'Asia/Tokyo',
    '日内瓦' => 'Europe/Zurich', '纽约' => 'America/New_York', '旧金山' => 'America/Los_Angeles',
    '雅加达' => 'Asia/Jakarta', '班加罗尔' => 'Asia/Kolkata'] as $city => $zone) {
    $items = runQuery($city, 'time')['items'];
    same(2, count($items), "Chinese city clock $city");
    same(true, str_contains($items[0]['subtitle'], $zone), "Chinese city zone $city");
}
checkQueries([
    '2024年3月1日 12:00 纽约' => '2024-03-02 01:00:00',
    '2024年3月1日 12:00 转 东京' => '2024-03-01 13:00:00',
    '2024年3月1日下午3点转纽约' => '2024-03-01 02:00:00',
    '2024年3月1日纽约下午3点转东京' => '2024-03-02 05:00:00',
    '纽约下午3点2024年3月1日转东京' => '2024-03-02 05:00:00',
    '纽约2024年3月1日 - 东京2024年3月1日' => '14小时',
    'UTC +8 2024年3月1日下午3点转东京' => '2024-03-01 16:00:00',
    '2024年3月1日 12:00 纽约到2024年3月1日 12:00 东京' => '14小时',
], 'time');
same(6, count(runQuery('世界', 'time')['items']), 'Chinese world dashboard');
same(6, count(runQuery('世界时钟', 'time')['items']), 'Chinese world clock keyword');
putenv('language=zh_TW');
checkQueries([
    '2024年3月1日下午3點轉紐約' => '2024-03-01 02:00:00',
    '2024年3月1日倫敦下午3點轉雪梨' => '2024-03-02 02:00:00',
], 'time');
same(6, count(runQuery('世界時鐘', 'time')['items']), 'Traditional Chinese world clock keyword');
putenv('language');
// These two zones are a full day apart, regardless of the time the tests run.
putenv('date_format=Y-m-d H:i:s');
putenv('timezone=Pacific/Kiritimati');
$local = new DateTimeImmutable('today', new DateTimeZone('Pacific/Kiritimati'));
checkQueries([
    'today Pacific/Honolulu' => $local->format('Y-m-d H:i:s'),
    '12:00 Pacific/Honolulu' => $local->format('Y-m-d') . ' 12:00:00',
    'tomorrow 09:30 Pacific/Honolulu' => $local->modify('+1 day')->format('Y-m-d') . ' 09:30:00',
    '2024-03-01 Pacific/Honolulu' => '2024-03-02 00:00:00',
], 'time');
putenv('language=zh_TW');
checkQueries(['明天上午9點 Pacific/Honolulu' => $local->modify('+1 day')->format('Y-m-d') . ' 09:00:00'], 'time');
putenv('language=zh_CN');
$year = (int) (new DateTimeImmutable('now', new DateTimeZone('Pacific/Honolulu')))->format('Y');
checkQueries(['今天 Pacific/Honolulu' => $local->format('Y-m-d H:i:s'),
    '今年年底 Pacific/Honolulu' => ($year + 1) . '-01-01 23:59:59',
    '1月1日 Pacific/Honolulu' => $year . '-01-02 00:00:00'], 'time');
// Kiritimati is in 2026, Honolulu is still in 2025. A leading quantity is never a zone.
$yearBoundary = new DateTimeImmutable('2025-12-31T20:00:00Z');
foreach (['zh_CN', 'zh_TW'] as $language) {
    putenv("language=$language");
    foreach ([
        '+1 天 今年 Pacific/Honolulu' => '2025-01-03 00:00:00',
        '+5 天 今年 Pacific/Honolulu' => '2025-01-07 00:00:00',
        '+1天今年 檀香山' => '2025-01-03 00:00:00',
        '加 1 天 今年 Pacific/Honolulu' => '2025-01-03 00:00:00',
        '减 1 天 去年 Pacific/Honolulu' => '2024-01-01 00:00:00',
        '加1天 2024年3月1日' => '2024-03-02 00:00:00',
        '加 1 天 2024年3月1日' => '2024-03-02 00:00:00',
        '减1天 2024年3月1日' => '2024-02-29 00:00:00',
        '減去 1 天 2024年3月1日' => '2024-02-29 00:00:00',
        '加上2个月 2024年1月31日' => '2024-03-31 00:00:00',
        '加上1个月加2天 2024年1月31日' => '2024-03-02 00:00:00',
        '+1 day 明年 Pacific/Honolulu' => '2026-01-03 00:00:00',
        '-1 天 去年 Pacific/Honolulu' => '2024-01-01 00:00:00',
        '+1 天 2025年' => '2025-01-02 00:00:00',
        '+1 天 2024年2月29日' => '2024-03-01 00:00:00',
        '+1个月+2天2024年1月31日' => '2024-03-02 00:00:00',
        str_repeat('-1 月 ', 24) . '今年' => '2024-01-01 00:00:00',
        '今年 +1000年' => '3026-01-01 00:00:00',
    ] as $query => $expected) {
        $timer = (new CalculateAnything($query))->getCalculator('time');
        same($expected, $timer->processQuery($yearBoundary)[0]['arg'] ?? null, "$language $query");
    }
    foreach (['今天+今年', '今天 2025年', '今天 +2024年3月1日', '+2024年3月1日', '加2024年3月1日',
        '今天加2024年3月1日', '+100 2024年3月1日', '+1000 2024年3月1日', '2024年3月1日 轉 -5'] as $query) {
        invalid($query, 'time');
    }
}
// Shanghai has entered 2025 while New York is still in 2024.
putenv('timezone=Asia/Shanghai');
$newYear = new DateTimeImmutable('2025-01-01T01:00:00Z');
foreach (['zh_CN', 'zh_TW'] as $language) {
    putenv("language=$language");
    foreach ([
        'GMT+8 下周一上午9点' => '2025-01-06 09:00:00', 'UTC+0800 下週一上午9點' => '2025-01-06 09:00:00',
        '下周一上午9点 GMT+8' => '2025-01-06 09:00:00', '今年 -0500 星期一上午9点' => '2024-01-01 22:00:00',
        '今年 UTC-5 周一上午9點' => '2024-01-01 22:00:00', '今年 -0500 Mon 09:00' => '2024-01-01 22:00:00',
        '今年 UTC-05:00 Monday 09:00' => '2024-01-01 22:00:00',
        '2024年3月1日 1200 下周一' => '2024-03-04 12:00:00', '2024年3月1日 1200 下週一' => '2024-03-04 12:00:00',
        '2024年3月1日 3pm 下周一' => '2024-03-04 15:00:00', '2024年3月1日 3pm 下週一' => '2024-03-04 15:00:00',
        '今年 -530 下周一上午9点' => '2024-01-08 22:30:00', '今年 -530 下週一上午9點' => '2024-01-08 22:30:00',
        '今天 +100 Monday' => '2026-11-30 00:00:00', '下午3点明天' => '2025-01-02 15:00:00',
        '下午3點明天' => '2025-01-02 15:00:00', '3pm yesterday' => '2024-12-31 15:00:00',
        '今年 UTC-5 天' => '2024-12-27 08:00:00', '今年 UTC -5 days' => '2024-12-27 08:00:00',
        '纽约今年3月1日' => '2024-03-01 13:00:00', '紐約 3月1日 下午3點 轉 東京' => '2024-03-02 05:00:00',
        '纽约1月31日加1个月' => '2024-02-29 13:00:00', '东京今年' => '2024-12-31 23:00:00',
        '纽约2024年3月1日到东京2024年3月1日几小时' => $language === 'zh_TW' ? '14小時' : '14小时',
    ] as $query => $expected) {
        $timer = new Workflow\Tools\Time(new CalculateAnything(), Alfred\cleanQuery($query));
        same($expected, $timer->processQuery($newYear)[0]['arg'], "$language $query");
    }
    foreach (['今年 +1 天 America/New_York', '今年 +1天 America/New_York', '今年 + 1 天 America/New_York',
        '今年 +1 工作日 America/New_York', '今年 +1 wd America/New_York', '今年 +1 workday America/New_York',
        '今年 +1 min加1天减1分钟 America/New_York', '今年 +1 day加1小時減1小時 America/New_York',
        '1月1日 +1 day America/New_York', '1月1日 America/New_York +1 天', '明年1月1日 - 365 天 America/New_York'] as $query) {
        $timer = new Workflow\Tools\Time(new CalculateAnything(), Alfred\cleanQuery($query));
        $items = $timer->processQuery($newYear);
        same('2024-01-02 13:00:00', $items[0]['arg'], "$language $query");
        same('1704171600', $items[2]['arg'], "timestamp for $language $query");
    }
    checkQueries(['2024年1月30日23点59分加1个月加2min减1秒' => '2024-03-01 00:00:59',
        '2024年1月30日23點59分加1個月加2min減1秒' => '2024-03-01 00:00:59',
        '毫秒 直到 +500 毫秒' => '500毫秒', '微秒 到 +1 微秒' => '1微秒'], 'time');
}
// Havana skipped midnight on 10 March 2024. Only an explicit clock in the gap is invalid.
putenv('timezone=America/Havana');
foreach (['en_EN' => ['today', 'tomorrow', 'yesterday'], 'zh_CN' => ['今天', '明天', '昨天'],
    'zh_TW' => ['今天', '明天', '昨天']] as $language => [$todayWord, $tomorrowWord, $yesterdayWord]) {
    putenv("language=$language");
    foreach ([$todayWord => 10, $tomorrowWord => 9, $yesterdayWord => 11, 'next Sunday' => 9] as $word => $day) {
        $now = new DateTimeImmutable("2024-03-$day 15:00 UTC");
        $timer = (new CalculateAnything("$word America/Havana"))->getCalculator('time');
        same('2024-03-10 01:00:00', $timer->processQuery($now)[0]['arg'] ?? null, "$language $word on midnight gap");
        $timer = (new CalculateAnything("$word 00:00 America/Havana"))->getCalculator('time');
        same(false, $timer->processQuery($now)[0]['valid'] ?? true, "$language $word explicit midnight");
    }
}
putenv('language');
checkQueries(['start of 1990 America/Lima to America/Lima' => '1990-01-01 01:00:00'], 'time');
invalid('1990-01-01 00:00 America/Lima', 'time');
putenv('timezone=America/New_York');
invalid('2024-03-10 02:30', 'time');
checkQueries(['2024-03-10T06:59:59Z' => '2024-03-10 01:59:59', '2024-03-10T07:00:00Z' => '2024-03-10 03:00:00',
    '2024-11-03T06:00:00Z' => '2024-11-03 01:00:00',
    '2024-03-09T15:00:00Z + 1 day' => '2024-03-10 11:00:00', '2024-03-09 10:00 + 1 day' => '2024-03-10 10:00:00',
    '2024-03-09 10:00 + 24 hours' => '2024-03-10 11:00:00', '2024-03-10 03:30 - 1 hour' => '2024-03-10 01:30:00',
    '2024-02-29T01:00:00Z + 1 year + 1 day' => '2025-02-28 20:00:00',
], 'time');
putenv('date_format=Y-m-d H:i:s P');
checkQueries(['2024-11-03T05:30:00Z + 60 minutes' => '2024-11-03 01:30:00 -05:00',
    '2024-11-03 00:30 + 1 hour + 3600 seconds' => '2024-11-03 01:30:00 -05:00'], 'time');
putenv('timezone=invalid/zone');
invalid('now', 'time');
putenv('timezone=UTC');
putenv('date_format');

checkQueries([
    '#09f to rgb' => 'rgb(0, 153, 255)', '#f000 to rgb' => 'rgba(255, 0, 0, 0)',
    'rgb(1,2,3) to hex' => '#010203', 'rgba(255,0,0,0.5) to hex' => '#ff000080',
    'rgb(100% 0% 0% / 0%) to hex' => '#ff000000', 'hsl(-120,100%,50%) to hex' => '#0000ff',
    '#fff to hsl' => 'hsl(0, 0%, 100%)', '#000 to cmyk' => 'cmyk(0%, 0%, 0%, 100%)',
    'hwb(60 0% 0%) to hex' => '#ffff00', 'hsb(120 100% 100%) hex' => '#00ff00',
    '#ffff00 to hwb' => 'hwb(60 0% 0%)',
    'cmyk(0%,100%,100%,0%) hex' => '#ff0000', 'lab(0% 0 0) to hex' => '#000000',
], 'color');
foreach (['#123456', '#000000', '#ffffff', '#85cbfa80'] as $hex) {
    $items = runQuery($hex, 'color')['items'];
    same(8, count($items), 'all color targets');
    foreach ($items as $item) {
        checkQueries([$item['arg'] . ' to hex' => $hex], 'color');
    }
}
foreach (['no color to hex', '#foo to rgb', 'rgba(0,0,0,2) to hex', 'rgb(0,400,3) to hex', '#fff to unknown',
    'rgb(1/2/3) to hex', 'rgb(1 2 / 3) to hex', 'rgb(1,2,3//0.5) to hex'] as $color) {
    invalid($color, 'color');
}

$today = new DateTimeImmutable('today', new DateTimeZone('UTC'));
$tomorrow = $today->modify('+1 day')->format('Y-m-d H:i:s');
$yesterday = $today->modify('-1 day')->format('Y-m-d H:i:s');
putenv('date_format=Y-m-d H:i:s');
foreach (['es_ES' => ['mañana', 'ayer', 'horas hasta mañana'], 'sv_SE' => ['imorgon', 'igår', 'timmar tills imorgon']] as $locale => $words) {
    putenv("language=$locale");
    checkQueries([$words[0] => $tomorrow, $words[1] => $yesterday], 'time');
    same(true, str_contains(runQuery($words[2], 'time')['items'][0]['subtitle'], $tomorrow), 'count down to midnight');
}
putenv('language=es_ES');
invalid('2024-03 horas', 'time');
checkQueries(["1 Lev Bu\u{0301}lgaro a BGN" => '1 BGN', "1 Króna Islande\u{0301}s a ISK" => '1 ISK']);
checkQueries(['10 días a horas' => '240 horas', '120 más 30%' => '156', '100 más iva' => '116', '2 kilómetros a metros' => '2,000 m']);
putenv('date_format=j F Y');
checkQueries(['inicio de 2020' => '1 enero 2020'], 'time');
checkQueries(['días hasta hoy' => '0 días'], 'time');
putenv('language=sv_SE');
invalid('2024-3-1 timmar', 'time');
checkQueries(['2 timmar till minuter' => '120 minuter', '40 som % av 50' => '40 är 80% av 50']);
checkQueries(['1sek till min' => '0.016666667 minuter', '1sek till sek' => '1 SEK']);
checkQueries(['dagar tills tomorrow' => '1 dag', 'början av 2022' => '1 januari 2022'], 'time');
checkQueries(['dagar tills idag' => '0 dagar', 'början av år' => '1 januari ' . gmdate('Y')], 'time');
putenv('date_format');
putenv('language=zh_CN');
invalid('2024-03 小时', 'time');
checkQueries(['距离现在 America/New_York 还有几秒' => '0秒', '现在到现在 GMT+8' => '0秒'], 'time');
checkQueries(['100公里转米' => '100,000 m', '1公里等于多少米' => '1,000 m', '10天转小时' => '240 小时',
    '1平方公釐转平方毫米' => '1 mm2', '1美制加侖換公升' => '3.78541178 l',
    '1俄羅斯盧布换俄罗斯卢布' => '1 RUB',
    '100紐西蘭幣轉新西兰元' => '100 NZD', '100印尼盾轉印度尼西亚卢比' => '100 IDR',
    '100＄转美元' => '100 USD', '100￥转日元' => '100 JPY', '100RMB转人民币' => '100 CNY',
    '1圣赫勒拿群岛磅转圣赫勒拿镑' => '1 SHP', '1格瑞那達元轉東加勒比元' => '1 XCD',
    '12像素转rem基准20' => '0.6rem',
    '1天多少小时' => '24 小时', '20是50的百分之多少' => '20 占 50 的 40%',
    '20占50的百分比' => '20 占 50 的 40%', '１００加１６％' => '116', '100的15%' => '15',
    '20 占 50 的百分比' => '20 占 50 的 40%', '20 是 50 的百分之几' => '20 占 50 的 40%',
    '20 占 50 的多少%' => '20 占 50 的 40%', '20 是 50 的百分之多少' => '20 占 50 的 40%',
    '400加增值税' => '464', '12像素转rem' => '0.75rem', '1千字节转比特' => '8,000 bit',
    '100km to m' => '100,000 m']);
checkQueries(['400' => '400 的增值税为 64'], 'vat');
checkQueries(['2020年12月31日' => '2020年12月31日 00:00:00', '距离明天还有几天' => '1天'], 'time');
putenv('date_format=Y-m-d H:i:s');
checkQueries([
    '今年' => $today->format('Y-01-01 00:00:00'), '12月' => $today->format('Y-12-01 00:00:00'),
    '去年' => $today->modify('first day of january last year')->format('Y-m-d H:i:s'),
    '明年' => $today->modify('first day of january next year')->format('Y-m-d H:i:s'),
    '2025年' => '2025-01-01 00:00:00', '2025年12月' => '2025-12-01 00:00:00',
    '今年加3天' => $today->format('Y-01-04 00:00:00'), '2025年12月 下午3点' => '2025-12-01 15:00:00',
    '2025年12月加1天' => '2025-12-02 00:00:00', '2025年 - 2026年' => '1年',
    '今天加3月' => $today->modify('first day of +3 months')->format('Y-m-')
        . min($today->format('d'), $today->modify('first day of +3 months')->format('t')) . ' 00:00:00',
    '2024年3月1日 - 3月' => '2023-12-01 00:00:00', '2024年3月1日 - 13月' => '2023-02-01 00:00:00',
    '2024年3月1日 - 2025年3月' => '1年', '2024年3月31日减1个月' => '2024-02-29 00:00:00',
    '2024年3月1日 - 3月 + 1天' => '2023-12-02 00:00:00', '2024年3月1日 - 3个月 + 1天' => '2023-12-02 00:00:00',
    '2024年3月1日减3月加1天' => '2023-12-02 00:00:00', '2024年1月31日加1个月加1天到2024年3月5日' => '4天',
    '2024年1月31日加1个月上午9点' => '2024-02-29 09:00:00', '2024年3月31日减1个月上午9点' => '2024-02-29 09:00:00',
    '2024年1月31日加1个月加1天上午9点' => '2024-03-01 09:00:00', '2024年2月29日加1年下午3点' => '2025-02-28 15:00:00',
    '2024年1月31日加1个月晚上12点半' => '2024-03-01 00:30:00',
    '2024年1月31日加1个月上午9点到2024年3月1日上午10点多少小时' => '25小时',
    '2024年3月1日 - 2月 15:00' => '2024-01-01 15:00:00', '2024年3月1日 - 1月 下午3点' => '2024-02-01 15:00:00',
    '2024年3月1日 - 1月 America/New_York' => '2024-02-01 05:00:00',
    '2024年3月1日 - 13月 下午3点' => '2023-02-01 15:00:00', '2024年3月1日 - 0月 15:00' => '2024-03-01 15:00:00',
    '2024年3月31日 - 1月 15:00 + 1天' => '2024-03-01 15:00:00', '2024年3月31日 - 1月 12点' => '2024-02-29 12:00:00',
    '2024年3月1日 - 1月 3pm' => '2024-02-01 15:00:00', '2024年3月1日 - 1月 3 pm' => '2024-02-01 15:00:00',
    '2024年3月1日 - 1月 3pm加1天' => '2024-02-02 15:00:00', '2024年3月1日-1月3.15pm' => '2024-02-01 15:15:00',
    '2024年3月1日 - 1月 10am GMT+8' => '2024-02-01 02:00:00', '2024年2月 3pm' => '2024-02-01 15:00:00',
    '今年3月1日 - 3月 下午3点' => ((int) $today->format('Y') - 1) . '-12-01 15:00:00',
    '今年3月1日 - 3月1日' => '0秒', '今年3月1日 - 3月1日 下午3点' => '15小时', '今年3月1日到3月 下午3点' => '15小时',
    '今年2月1日 - 2月1日 15:00' => '15小时', '2024年1月1日 - 2024年1月 15:00' => '15小时',
    '2024年3月1日-2024年2月29日' => '1天', '今年3月1日-3月1日 下午3点' => '15小时',
    '今年3月1日 -3月1 12:00' => '12小时', '2024年3月1日- 1月 12:00' => '2024-02-01 12:00:00',
    '2024年3月31日-1月-3天' => '2024-02-26 00:00:00', '2024年3月31日-1月+3天' => '2024-03-03 00:00:00',
    '2024年3月31日 - 1月 15:00 到 2024年3月1日 15:00' => '1天',
    '2024年3月1日 - 3天 + 1天' => '2024-02-28 00:00:00',
    '2024年2月29日加1年' => '2025-02-28 00:00:00', '2024年3月1日晚上0点半' => '2024-03-01 00:30:00',
    '2024年3月1日下午3点半' => '2024-03-01 15:30:00',
    '2024年3月1日中午12点' => '2024-03-01 12:00:00',
    '2024年3月1日中午11点半' => '2024-03-01 11:30:00', '2024年3月1日中午1点' => '2024-03-01 13:00:00',
    '2024年3月1日13点' => '2024-03-01 13:00:00', '2024年3月1日下午15点' => '2024-03-01 15:00:00',
    '2024年3月1日晚上21点' => '2024-03-01 21:00:00', '2024年3月1日凌晨0点' => '2024-03-01 00:00:00',
    '晚上12点' => $tomorrow, '2024年12月31日晚上12点' => '2025-01-01 00:00:00',
    '2024年3月1日凌晨1点' => '2024-03-01 01:00:00', '2024年2月29日3点整' => '2024-02-29 03:00:00',
    '2024年3月1日到2024年3月6日' => '5天',
    '2024年3月1日到2024年3月6日多少天' => '5天', '2024年1月1日到2024年3月1日有几天' => '60天',
    '2024年1月1日到2024年3月1日相差多少天' => '60天',
    '从2024年1月到2024年3月多少天' => '60天', '2024年1月到2024年3月' => '2个月',
    '今天到明天' => '1天', '今天到明天多少天' => '1天', '今天到明天还有几天' => '1天',
    '天 到 明天' => '1天', '天 直到 明天' => '1天',
    '今天到明天几小时' => '24小时', '今天到明天多少分钟' => '1440分钟', '今天到明天多少秒' => '86400秒',
    '12月31日' => $today->format('Y') . '-12-31 00:00:00',
    '今年年底' => $today->format('Y') . '-12-31 23:59:59',
    '到12月31日还有几天' => $today->diff($today->modify('31 December'))->days . '天',
    '明天下午3点半' => $today->modify('+1 day')->format('Y-m-d') . ' 15:30:00',
    '下周五' => $today->modify('monday next week +4 days')->format('Y-m-d H:i:s'),
], 'time');
foreach (['小时 到 明天', '距离明天还有多少小时', '距离明天还有多少分钟', '距离明天还有多少秒'] as $query) {
    same(true, str_contains(runQuery($query, 'time')['items'][0]['subtitle'], $tomorrow), $query);
}
foreach (['2024年13月', '2023年2月29日', '2024年2月290日', '2024年2月30日到明天', '3点60分', '下午0点', '中午0点半',
    '2024年3月1日 - 2月30日 15:00', '2024年3月1日 - 1月 25:00', '2024年3月1日 - 1月 上午13点',
    '2024年3月1日-1月3天', '2024年3月1日 - 1月 3小时',
    '凌晨13点', '上午13点', '晚上13点', '中午13点', '中午10点', '凌晨23点', '晚上24点', '下午25点'] as $query) {
    invalid($query, 'time');
}
putenv('date_format=Y-m-d');
foreach (['3星期后' => 21, '3个星期后' => 21, '3日后' => 3, '3日前' => -3, '3個星期後' => 21] as $query => $days) {
    checkQueries([$query => $today->modify("$days days")->format('Y-m-d')], 'time');
}
putenv('timezone=America/New_York');
checkQueries(['2024年3月10日至2024年3月11日有几天' => '1天', '2024年3月10日至2024年3月11日多少小时' => '23小时'], 'time');
putenv('timezone=UTC');
putenv('date_format');
putenv('language=zh_TW');
invalid('2024-3-1 小時', 'time');
checkQueries(['現在到現在 America/New_York 有幾小時' => '0小時'], 'time');
checkQueries(['100公里轉公尺' => '100,000 m', '10天轉小時' => '240 小時', '20佔50的百分比' => '20 佔 50 的 40%',
    '1美制加仑换升' => '3.78541178 l', '1新加坡元轉星元' => '1 SGD',
    '1新西兰元轉紐西蘭幣' => '1 NZD',
    '100馬來西亞令吉轉马来西亚林吉特' => '100 MYR', '12畫素轉rem基準20' => '0.6rem',
    '20 佔 50 的百分比' => '20 佔 50 的 40%', '20 是 50 的百分之幾' => '20 佔 50 的 40%',
    '8位元換位元組' => '1 B', '12像素轉rem' => '0.75rem', '116減營業稅' => '100']);
checkQueries(['400' => '400 的營業稅為 64'], 'vat');
checkQueries(['2024年3月1日加3個工作日' => '2024年3月6日 00:00:00'], 'time');
checkQueries(['2024年1月31日加1個月' => '2024年2月29日 00:00:00', '2024年2月29日晚上0點' => '2024年2月29日 00:00:00'], 'time');
checkQueries(['2024年3月1日減3個月加1天' => '2023年12月2日 00:00:00',
    '2024年3月31日 - 1月 下午3點' => '2024年2月29日 15:00:00', '2024年3月1日 - 13月 15:00' => '2023年2月1日 15:00:00',
    '2024年3月1日 － １月 １５：００ GMT＋８' => '2024年2月1日 07:00:00',
    '今年3月1日至3月 下午3點' => '15小時', '今年3月1日 - 3月1號 下午3點' => '15小時',
    '2024年1月31日加1個月上午9點' => '2024年2月29日 09:00:00', '2024年2月29日加1年下午3點' => '2025年2月28日 15:00:00',
    '2024年2月29日加1年加1天' => '2025年3月1日 00:00:00', '2024年3月1日晚上9點' => '2024年3月1日 21:00:00'], 'time');
invalid('上午13點', 'time');
invalid('中午10點', 'time');
checkQueries(['1幣安幣轉BNB' => '1 BNB', '1离岸人民币轉CNH' => '1 CNH', '1加勒比盾轉XCG' => '1 XCG',
    '1塞拉利昂利昂轉SLE' => '1 SLE', '1津巴布韦金元轉ZWG' => '1 ZWG', '1索拉納換sol' => '1 SOL']);
checkQueries(['2024年1月1日至2024年3月1日有幾天' => '60天', '2024年2月29日晚上12點半' => '2024年3月1日 00:30:00'], 'time');
checkQueries(['#09f 轉 rgb' => 'rgb(0, 153, 255)'], 'color');
putenv('language=not_a_language');
checkQueries(['1km m' => '1,000 m']);

foreach (['en_EN', 'es_ES', 'sv_SE', 'zh_CN', 'zh_TW'] as $locale) {
    putenv("language=$locale");
    $catalogue = new CalculateAnything();
    same($locale, $catalogue->getSetting('language'), 'selected language');
    foreach ($catalogue->getCalculator('units')->listAvailable() as $unit) {
        $code = $unit['arg'];
        $items = $catalogue->getCalculator('units', "1$code to $code")->processQuery();
        same('1', $items[0]['arg'] ?? null, "$locale unit $code");
        $label = $unit['autocomplete'];
        $items = $catalogue->getCalculator('units', "1$label to $code")->processQuery();
        same('1', $items[0]['arg'] ?? null, "$locale unit name $label");
    }
    foreach ($catalogue->getCalculator('currency')->listAvailable() as $currency) {
        $code = $currency['arg'];
        $items = (new CalculateAnything("1$code to $code"))->processQuery();
        same("1 $code", $items[0]['title'] ?? null, "$locale currency $code");
        $label = $currency['autocomplete'];
        $items = (new CalculateAnything("1$label to $code"))->processQuery();
        same("1 $code", $items[0]['title'] ?? null, "$locale currency name $label");
    }
    $translation = Alfred\loadTranslationsFile($locale);
    foreach (Alfred\loadTranslationsFile('en_EN') as $section => $messages) {
        if (is_array($messages)) {
            same([], array_diff_key($messages, $translation[$section]), "$locale missing $section translations");
        }
    }
    $coins = $catalogue->getCalculator('cryptocurrency');
    foreach ($catalogue->getKeywords('crypto_currency') as $alias => $symbol) {
        same($symbol, $coins->resolve($alias)[0] ?? null, "$locale alias $alias");
    }
}
putenv('language');

$assets = json_decode(file_get_contents(dirname(__DIR__) . '/data/crypto-currencies.json'), true, flags: JSON_THROW_ON_ERROR);
same(count($assets), count(array_unique(array_column($assets, 0))), 'unique CoinMarketCap IDs');
foreach ($assets as $slug => [$id, $symbol]) {
    same($id, $coins->resolve("@$slug")[1] ?? null, "exact ID for $symbol via @$slug");
}
foreach (['btc' => 1, 'sol' => 5426, 'steth' => 8085, 'bonk' => 23095, 'pepe' => 24478, 'usds' => 33039,
    'trump' => 35336, 'pol' => 28321, 'arb' => 11841, 'op' => 11840, 'ton' => 11419, '42' => 93] as $code => $id) {
    same($id, $coins->resolve((string) $code)[1] ?? null, "default ID for $code");
}

require __DIR__ . '/rates.php';

echo 'PHP ' . PHP_VERSION . " · $checks checks passed\n";
