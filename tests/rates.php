<?php

use Workflow\CalculateAnything;

/** Exercise the HTTP contract without spending API credits or touching the user's cache. */
final class OfflineWorkflow extends CalculateAnything
{
    public array $calls = [];
    public array $replies = [];

    public function doRequest(string $url, array $headers = []): array
    {
        $this->calls[] = [$url, $headers];
        if (!$this->replies) {
            throw new RuntimeException('Unexpected request to ' . parse_url($url, PHP_URL_HOST));
        }
        return array_shift($this->replies);
    }
}

$fixer = [
    'success' => true,
    'base' => 'EUR',
    'rates' => ['USD' => 1.25, 'JPY' => 200, 'MXN' => 20, 'CNY' => 9, 'TWD' => 40, 'SGD' => 1.75, 'CAD' => 1.5,
        'ARS' => 125, 'KGS' => 100, 'UZS' => 12500],
];
putenv('apikey_fixer=fixture-fixer');
putenv('apikey_coinmarket=fixture-crypto');
putenv('base_currencies=usd, EUR, USD, sgd');

$first = runQuery('100usd to eur');
same(0.2, $first['rerun'], 'cold cache');
same('1', $first['variables']['rerun'], 'Alfred rerun marker');
same(false, $first['items'][0]['valid'], 'loading is not copyable');
same(0.2, runQuery('1btc to usd')['rerun'], 'crypto rerun');
same(0.2, runQuery('1usd to btc')['rerun'], 'reverse crypto rerun');

putenv('rerun=1');
$app = new OfflineWorkflow('100usd to eur');
$app->replies = [['error' => ['code' => 101]], $fixer];
same('80 EUR', $app->processQuery()[0]['title'], 'APILayer fallback');
same(2, count($app->calls), 'successful quote is reused');
same('https', parse_url($app->calls[0][0], PHP_URL_SCHEME), 'Fixer scheme');
same(['apikey: fixture-fixer'], $app->calls[1][1], 'APILayer authentication');
same('fixer_apilayer', Alfred\readCache('fixer')['source'], 'remember successful provider');

// An unplanned crypto request would fail immediately in OfflineWorkflow.
foreach (['en_EN', 'es_ES', 'sv_SE', 'zh_CN', 'zh_TW'] as $locale) {
    putenv("language=$locale");
    foreach (['us dollar' => 'USD', 'us dollars' => 'USD', 'canadian dollar' => 'CAD', 'canadian dollars' => 'CAD',
        'yuan renminbi' => 'CNY', 'argentinian pesos' => 'ARS'] as $name => $code) {
        $expected = (new OfflineWorkflow("100 $code"))->processQuery();
        same($expected, (new OfflineWorkflow("100 $name"))->processQuery(), "$locale default targets for $name");
    }
}
putenv('language');

$app = new OfflineWorkflow('1 bitcoin in ethereum');
$app->replies = [[
    'status' => ['error_code' => '0'],
    'data' => [
        ['id' => 1, 'is_active' => 0, 'quote' => [['symbol' => 'USD', 'price' => 1]]],
        ['id' => 1, 'is_fiat' => 1, 'quote' => [['symbol' => 'USD', 'price' => 1]]],
        ['id' => 38552, 'symbol' => 'BTC', 'cmc_rank' => 1, 'quote' => [['symbol' => 'USD', 'price' => 7]]],
        ['id' => 1, 'symbol' => 'BTC', 'name' => 'Bitcoin', 'quote' => [['symbol' => 'USD', 'price' => 50000]]],
        ['id' => 1027, 'symbol' => 'ETH', 'name' => 'Ethereum', 'quote' => ['USD' => ['price' => 2500]]],
    ],
]];
same('20 ETH', $app->processQuery()[0]['title'], 'stable IDs override the rank of namesakes');
same(1, count($app->calls), 'fetch only requested IDs in one request');
same('id=1%2C1027&convert=USD', parse_url($app->calls[0][0], PHP_URL_QUERY), 'no API key in CMC URL');
same(['X-CMC_PRO_API_KEY: fixture-crypto'], $app->calls[0][1], 'CMC authentication');
putenv('rerun');
checkQueries([
    '100 us dollars in mexican pesos' => '1,600 MXN', '100 euros in dollars' => '125 USD',
    '100 euros as dollars' => '125 USD', '100€ to $' => '125 USD', '100¥ €' => '0.5 EUR',
    '100 RMB USD' => '13.89 USD', '100 C¥ in $' => '13.89 USD', '100 Japanese yen to USD' => '0.63 USD',
    '-100 usd to eur' => '-80 EUR', '100eur' => '125 USD', '1btc to usd' => '50,000 USD',
    '1usd to bitcoin' => '0.00002 BTC', '5 bitcoins in ethereum' => '100 ETH', '1eth btc' => '0.05 BTC',
    '0.1 bitcoin in dollars' => '5,000 USD', '1 ethereum to ¥' => '400,000 JPY',
    '0btc to usd' => '0 USD', '0usd to btc' => '0 BTC', '-1usd to btc' => '-0.00002 BTC',
    '1eur to btc' => '0.000025 BTC', '1 btc to eur' => '40,000 EUR',
    '1usd to sats' => '2,000 sats', '1000 satoshis to usd' => '0.5 USD',
]);
same('50,000 USD', $app->getCalculator('cryptocurrency', '1btc usd')->processQuery()[0]['title'], 'crypto calculator');
same('0.00002', runQuery('1000usd btc')['items'][0]['mods']['alt']['arg'], 'one USD, not one thousand');
same(['100 USD', '80 EUR', '140 SGD'], array_column(runQuery('100usd')['items'], 'title'), 'multiple default currencies');
putenv('apikey_fixer');
$partial = runQuery('1btc')['items'];
same('50,000 USD', $partial[0]['title'], 'USD quote does not require Fixer when other default targets do');
same(false, $partial[1]['valid'], 'missing Fixer for EUR');
same(false, $partial[2]['valid'], 'missing Fixer for SGD');
same('1 USD', runQuery('1usd')['items'][0]['title'], 'same-currency result survives missing Fixer key');
putenv('apikey_fixer=fixture-fixer');
putenv('currency_decimals=0');
checkQueries(['1usd to eur' => '1 EUR']);
putenv('currency_decimals');
putenv('decimal_separator=comma');
checkQueries(['0,1btc to USD' => '5,000 USD']);
putenv('decimal_separator');
putenv('language=zh_CN');
checkQueries(['100美元转人民币' => '720 CNY', '100美元兑换人民币' => '720 CNY',
    '0.5比特币换以太坊' => '10 ETH', '1比特币转聪' => '100,000,000 sats']);
putenv('language=zh_TW');
checkQueries(['100美元轉新台幣' => '3,200 TWD', '1比特幣換台幣' => '1,600,000 TWD']);
putenv('language=es_ES');
checkQueries(['100 dólares a pesos' => '1,600 MXN', '1 btc a dólares' => '50,000 USD']);
putenv('language=sv_SE');
checkQueries(['1 btc till usd' => '50,000 USD', '100 Kyrgyzstani som till USD' => '1.25 USD',
    '100 Uzbekistan som to USD' => '0.01 USD', '100 Kyrgyzstani som in USD' => '1.25 USD',
    '100 Uzbekistan som som USD' => '0.01 USD', '100 USD till Kyrgyzstani som' => '8,000 KGS']);
putenv('language');

putenv('custom_cryptocurrencies=["ExampleCoin"]');
$cache = Alfred\readCache('coinmarketcap');
$cache['quotes']['symbol:EXAMPLECOIN'] = ['price' => 99, 'last_updated' => time()];
Alfred\writeCache('coinmarketcap', $cache);
$app = new OfflineWorkflow('2examplecoin usd');
$app->replies = [['data' => [
    ['symbol' => 'EXAMPLECOIN', 'is_active' => 0, 'quote' => ['USD' => ['price' => 10]]],
    ['symbol' => 'ExampleCoin', 'quote' => [['symbol' => 'USD', 'price' => 3]]],
]]];
putenv('rerun=1');
same('6 USD', $app->processQuery()[0]['title'], 'refresh old ticker cache and match the only active coin');
same('symbol=EXAMPLECOIN&convert=USD', parse_url($app->calls[0][0], PHP_URL_QUERY), 'custom ticker query');
same('3 USD', (new OfflineWorkflow('1EXAMPLECOIN usd'))->processQuery()[0]['title'], 'reuse mixed-case quote');
same(3, count(Alfred\readCache('coinmarketcap')['quotes']), 'keep ID quotes and discard old symbol key');
$app = new OfflineWorkflow('1 ronin in usd');
$app->replies = [['data' => [['id' => 14101, 'symbol' => 'RON', 'name' => 'Ronin', 'quote' => [['symbol' => 'USD', 'price' => 2]]]]]];
same('2 USD', $app->processQuery()[0]['title'], 'explicit name resolves the coin instead of Romanian leu');
same('id=14101&convert=USD', parse_url($app->calls[0][0], PHP_URL_QUERY), 'request Ronin by ID');
Alfred\writeCache('fixer', array_replace_recursive($fixer, ['rates' => ['RON' => 5], 'last_updated' => time()]));
putenv('rerun');
checkQueries(['1ron to usd' => '0.25 USD', '1ronin to RON' => '8 RON', '1ron to ronin' => '0.125 RON (ronin)',
    '1＠ronin to RON' => '8 RON']);
putenv('currency_cache_hours=0.5');
Alfred\writeCache('fixer', $fixer + ['timestamp' => time() - 1801]);
same(0.2, runQuery('1eur to usd')['rerun'], 'fractional cache expiry');
$partial = runQuery('1btc');
same('50,000 USD', $partial['items'][0]['title'], 'keep crypto USD when refreshing fiat quotes');
same(0.2, $partial['rerun'], 'refresh only missing rates');
file_put_contents("$root/cache/fixer/rates.json", '{bad json');
same(0.2, runQuery('1eur to usd')['rerun'], 'corrupted cache');
Alfred\writeCache('fixer', [
    'success' => true, 'base' => 'EUR', 'rates' => ['USD' => 0, 'JPY' => 160], 'last_updated' => time(),
]);
invalid('1usd to eur');
Alfred\writeCache('coinmarketcap', ['data' => ['BTC' => ['price' => 17]], 'last_updated' => time()]);
same(0.2, runQuery('1btc to usd')['rerun'], 'ignore legacy ticker-only prices');
Alfred\writeCache('coinmarketcap', ['quotes' => [
    'id:1' => ['price' => 0, 'last_updated' => time()],
    'id:1027' => ['price' => 10, 'last_updated' => time() - 600],
    'id:5426' => ['price' => 5, 'last_updated' => time() - 3601],
]]);
same(0.2, runQuery('1btc to usd')['rerun'], 'zero price cannot be used');
same(0.2, runQuery('1sol to usd')['rerun'], 'one-hour default quote lifetime');
putenv('cryptocurrency_cache_hours=2');
checkQueries(['1sol to usd' => '5 USD']);
putenv('cryptocurrency_cache_hours');
checkQueries(['1eth to usd' => '10 USD']);
putenv('rerun=1');
$app = new OfflineWorkflow('1 42');
same([], $app->processQuery(), 'no automatic quote for two bare numbers');
same([], $app->calls, 'do not use API credits on ambiguous numbers');
$app = new OfflineWorkflow('1 42 to USD');
$app->replies = [['data' => [['id' => 93, 'symbol' => '42', 'quote' => ['USD' => ['price' => 6]]]]]];
same('6 USD', $app->processQuery()[0]['title'], 'explicit numeric ticker');
same('6 USD', (new OfflineWorkflow('1 42-coin to USD'))->processQuery()[0]['title'], 'cached numeric coin by slug');
$app = new OfflineWorkflow('1 DOGE to USD');
$app->replies = [['data' => [
    ['symbol' => 'DOGE', 'cmc_rank' => 0, 'quote' => ['USD' => ['price' => 1]]],
    ['symbol' => 'DOGE', 'cmc_rank' => null, 'quote' => ['USD' => ['price' => 2]]],
]]];
same(false, $app->processQuery()[0]['valid'], 'do not use a ticker if the provider omitted IDs');
same(false, isset(Alfred\readCache('coinmarketcap')['quotes']['id:74']), 'never cache ambiguous quotes');
$app = new OfflineWorkflow('1btc to usd');
$app->replies = [['status' => ['error_code' => 401, 'error_message' => 'fixture-crypto']]];
$failed = $app->processQuery();
same(false, $failed[0]['valid'], 'API error is not copyable');
same(false, isset($failed['rerun']), 'do not retry indefinitely');
same(false, str_contains(json_encode($failed), 'fixture-crypto'), 'avoid leaking secrets');
putenv('custom_cryptocurrencies=EXAMPLECOIN,OTHERCOIN,BTC');
putenv('crypto_public_api=1');
$app = new OfflineWorkflow('2BTC to EXAMPLECOIN');
$app->replies = [
    ['data' => [['id' => 1, 'quote' => ['USD' => ['price' => 50000]]]]],
    ['data' => [['symbol' => 'EXAMPLECOIN', 'quote' => ['USD' => ['price' => 5]]]]],
];
same('20,000 EXAMPLECOIN', $app->processQuery()[0]['title'], 'built-in ID and custom ticker');
same('id=1&convert=USD', parse_url($app->calls[0][0], PHP_URL_QUERY), 'custom list cannot replace BTC');
same('symbol=EXAMPLECOIN&convert=USD', parse_url($app->calls[1][0], PHP_URL_QUERY), 'second request for custom ticker');
same('/v3/cryptocurrency/quotes/latest', parse_url($app->calls[1][0], PHP_URL_PATH), 'key takes priority');
$upper = ['symbol' => 'OTHERCOIN', 'cmc_rank' => 2, 'quote' => ['USD' => ['price' => 2]]];
$mixed = ['symbol' => 'OtherCoin', 'cmc_rank' => 9, 'quote' => ['USD' => ['price' => 1]]];
foreach ([[$upper, $upper], [$upper, $mixed], [$mixed, $upper], [$upper, $mixed, $upper],
    [$upper, ['symbol' => 'othercoin', 'is_active' => 1]]] as $candidates) {
    $app = new OfflineWorkflow('1othercoin to usd');
    $app->replies = [['data' => $candidates]];
    same(false, $app->processQuery()[0]['valid'], 'ambiguous custom ticker is rejected in any order');
    same(false, isset(Alfred\readCache('coinmarketcap')['quotes']['custom:OTHERCOIN']), 'ambiguous quotes are not cached');
}

putenv('apikey_coinmarket');
putenv('crypto_public_api=0');
$app = new OfflineWorkflow('1sol to usd');
same(false, $app->processQuery()[0]['valid'], 'public quotes require opt-in');
same([], $app->calls, 'no requests without configuration');
putenv('crypto_public_api=1');
$app = new OfflineWorkflow('1 SOL to @wrapped-solana');
$app->replies = [['data' => [
    ['id' => 16116, 'symbol' => 'SOL', 'name' => 'Wrapped Solana', 'quote' => ['USD' => ['price' => 60]]],
    ['id' => 5426, 'symbol' => 'SOL', 'name' => 'Solana', 'quote' => ['USD' => ['price' => 90]]],
]]];
same('1.5 SOL (wrapped-solana)', $app->processQuery()[0]['title'], 'independent quotes for two SOL assets');
same([['https://pro-api.coinmarketcap.com/public-api/v3/cryptocurrency/quotes/latest?id=5426%2C16116&convert=USD', []]], $app->calls, 'keyless URL and headers');
same('90 USD', (new OfflineWorkflow('1solana in usd'))->processQuery()[0]['title'], 'cached Solana');
same('60 USD', (new OfflineWorkflow('1@wrapped-solana in usd'))->processQuery()[0]['title'], 'cached wrapped token');
same('60 USD', (new OfflineWorkflow('１＠wrapped-solana in usd'))->processQuery()[0]['title'], 'full-width slug');
putenv('base_currencies=USD');
$app = new OfflineWorkflow('1 888 in USD');
$app->replies = [['data' => [['id' => 33858, 'quote' => ['USD' => ['price' => 2]]]]]];
$item = $app->processQuery()[0];
same('id=33858&convert=USD', parse_url($app->calls[0][0], PHP_URL_QUERY), '888 with an explicit connector');
same('2 USD', $item['title'], 'one 888, not 1888 IN');
same('2', $item['arg'], 'numeric ticker clipboard');
foreach (['en_EN' => 'as', 'es_ES' => 'a', 'sv_SE' => 'som', 'zh_CN' => '转', 'zh_TW' => '換'] as $locale => $word) {
    putenv("language=$locale");
    same('2 USD', (new OfflineWorkflow("1 888 $word USD"))->processQuery()[0]['title'], "$locale numeric ticker");
}
putenv('language');
$app = new OfflineWorkflow('1 888 IN to USD');
$app->replies = [['data' => [['id' => 37609, 'quote' => ['USD' => ['price' => 3]]]]]];
same('5,664 USD', $app->processQuery()[0]['title'], 'preserve an explicit grouped amount of IN');
same('id=37609&convert=USD', parse_url($app->calls[0][0], PHP_URL_QUERY), 'requested IN by ID');
same('2 USD', (new OfflineWorkflow('1 888 in USD'))->processQuery()[0]['title'], 'both IDs cached independently');
$app = new OfflineWorkflow('1 401JK');
$app->replies = [['data' => [['id' => 38992, 'quote' => ['USD' => ['price' => 6]]]]]];
same('6 USD', $app->processQuery()[0]['title'], 'digit-leading ticker uses the configured target');
same('6 USD', (new OfflineWorkflow('1 401JK USD'))->processQuery()[0]['title'], 'digit-leading ticker and implicit target');
$app = new OfflineWorkflow('1 bitcoin cash');
$app->replies = [['data' => [['id' => 1831, 'quote' => ['USD' => ['price' => 300]]]]]];
same('300 USD', $app->processQuery()[0]['title'], 'complete name before ticker pair');
$app = new OfflineWorkflow('1DOGE to USD');
$app->replies = [['status' => ['error_code' => 429]]];
$limited = $app->processQuery();
same(false, isset($limited['rerun']), 'no retry loop when rate limited');
same(true, str_contains($limited[0]['title'], 'limit'), 'localized rate limit error');

putenv('currency_provider=frankfurter');
$app = new OfflineWorkflow('100cny to cnh');
$app->replies = [[
    ['base' => 'USD', 'quote' => 'CNH', 'rate' => 7.1],
    ['base' => 'USD', 'quote' => 'CNY', 'rate' => 7],
    ['base' => 'USD', 'quote' => 'ZWG', 'rate' => 26],
    ['base' => 'USD', 'quote' => 'XCG', 'rate' => -2],
    ['base' => 'EUR', 'quote' => 'SLE', 'rate' => 500],
    ['base' => 'USD', 'quote' => 'BTC', 'rate' => 0.25],
]];
same('101.43 CNH', $app->processQuery()[0]['title'], 'onshore and offshore yuan are distinct');
same([['https://api.frankfurter.dev/v2/rates?base=USD', []]], $app->calls, 'never send a Fixer key to Frankfurter');
same(['USD' => 1.0, 'CNH' => 7.1, 'CNY' => 7.0, 'ZWG' => 26.0], array_map('floatval', Alfred\readCache('frankfurter')['rates']), 'validate public reference rates');
putenv('rerun');
checkQueries(['1SOL to ZWG' => '2,340 ZWG', '1USD to ZWG' => '26 ZWG']);
invalid('1VED to USD');
invalid('1SLE to USD');
putenv('currency_provider=fixer');
invalid('1USD to ZWG');
putenv('crypto_public_api');
putenv('currency_provider');

file_put_contents("$root/keep", 'safe');
symlink("$root/keep", "$root/cache/fixer/link");
same(true, Alfred\emptyCacheDirectory(), 'clear cache');
same('safe', file_get_contents("$root/keep"), 'cache cleanup does not follow symlinks');
same([], Alfred\readCache('fixer'), 'fiat cache cleared');
same([], Alfred\readCache('frankfurter'), 'public rate cache cleared');
same([], Alfred\readCache('coinmarketcap'), 'crypto cache cleared');
unlink("$root/keep");
rmdir("$root/cache");
mkdir("$root/outside");
symlink("$root/outside", "$root/cache");
same(false, Alfred\writeCache('fixer', $fixer), 'refuse a linked cache directory');
same(false, Alfred\updateCache('coinmarketcap', static fn(array $cache) => $cache), 'refuse a linked cache when merging');
same(false, is_dir("$root/outside/fixer"), 'do not create directories via cache symlink');
same(false, is_dir("$root/outside/coinmarketcap"), 'do not create a lock or cache outside the workflow');
same(false, Alfred\emptyCacheDirectory(), 'do not clear the symlink target');
unlink("$root/cache");
rmdir("$root/outside");
putenv('alfred_workflow_data');
same(false, Alfred\emptyCacheDirectory(), 'no cache cleanup without workflow data directory');
putenv("alfred_workflow_data=$root");
