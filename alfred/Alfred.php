<?php

namespace Alfred;

function getWorkflowPath(): string
{
    return dirname(__DIR__);
}

function workflowDir(string $path = ''): string
{
    return getWorkflowPath() . $path;
}

function getVariable(string $key, mixed $default = null): mixed
{
    $value = getenv($key);
    if ($value === false || $value === '') {
        return $default;
    }
    if ($value[0] === '[' || $value[0] === '{') {
        $decoded = json_decode($value, true);
        if (is_array($decoded)) {
            return $decoded;
        }
    }
    return match ($value) {
        'true' => true,
        'false' => false,
        default => $value,
    };
}

function cleanQuery(string $query): string
{
    $query = mb_strtolower($query, 'UTF-8');
    if (class_exists(\Normalizer::class)) {
        $query = \Normalizer::normalize($query) ?: $query;
    } else {
        $query = strtr($query, [
            "a\u{030a}" => 'å', "a\u{0308}" => 'ä', "o\u{0308}" => 'ö',
            "n\u{0303}" => 'ñ', "o\u{0301}" => 'ó', "i\u{0301}" => 'í', "a\u{0301}" => 'á',
            "e\u{0301}" => 'é', "u\u{0301}" => 'ú', "c\u{030c}" => 'č', "a\u{0303}" => 'ã',
        ]);
    }
    $query = strtr($query, [
        '０' => '0', '１' => '1', '２' => '2', '３' => '3', '４' => '4',
        '５' => '5', '６' => '6', '７' => '7', '８' => '8', '９' => '9',
        '＋' => '+', '－' => '-', '−' => '-', '％' => '%', '，' => ',', '．' => '.',
        '：' => ':', '（' => '(', '）' => ')', '＃' => '#', '＝' => '=', '￥' => '¥', '＄' => '$', '＠' => '@',
    ]);
    return trim(preg_replace('/\s+/u', ' ', $query) ?? '');
}

function getLanguage(): string
{
    $lang = getVariable('language', 'en_EN');
    if (is_array($lang)) {
        $lang = $lang['code'] ?? '';
    }
    $lang = match ($lang) {
        'zh-Hans', 'zh_Hans', 'zh-CN', 'zh_SG' => 'zh_CN',
        'zh-Hant', 'zh_Hant', 'zh-TW', 'zh_HK' => 'zh_TW',
        default => $lang,
    };
    return is_string($lang) && preg_match('/^[a-z]{2,3}_[A-Z]{2}$/D', $lang) ? $lang : 'en_EN';
}

function getTranslationsPath(string $file = ''): string
{
    return workflowDir('/lang/') . $file;
}

function loadTranslationsFile(string $lang): array
{
    static $files = [];
    if (isset($files[$lang])) {
        return $files[$lang];
    }
    if (!preg_match('/^[a-z]{2,3}_[A-Z]{2}(?:-keys)?$/D', $lang)) {
        return [];
    }
    $file = getTranslationsPath($lang . '.php');
    $data = is_file($file) ? require $file : [];
    return $files[$lang] = is_array($data) ? $data : [];
}

function getTranslation(string $key = '', ?string $lang = null): array
{
    $lang ??= getLanguage();
    $translations = loadTranslationsFile('en_EN');
    if ($lang !== 'en_EN') {
        $translations = array_replace_recursive($translations, loadTranslationsFile($lang));
    }
    return $key === '' ? $translations : ($translations[$key] ?? []);
}

/** Outside Alfred there is no persistent cache unless a data directory was supplied. */
function getDataPath(string $inner = ''): ?string
{
    $base = rtrim((string) getenv('alfred_workflow_data'), '/');
    if (!str_starts_with($base, '/') || str_contains($base . '/', '/../')) {
        return null;
    }
    return $inner === '' ? $base : "$base/$inner";
}

function createDir(string $path): bool
{
    return is_dir($path) || @mkdir($path, 0700, true) || is_dir($path);
}

function cacheDirectory(string $provider): ?string
{
    $root = getDataPath('cache');
    if (!$root || !in_array($provider, ['fixer', 'frankfurter', 'coinmarketcap'], true) || is_link($root) || is_link("$root/$provider")) {
        return null;
    }
    return "$root/$provider";
}

function readCache(string $provider): array
{
    $dir = cacheDirectory($provider);
    if (!$dir || is_link("$dir/rates.json") || !is_file("$dir/rates.json")) {
        return [];
    }
    $data = json_decode((string) @file_get_contents("$dir/rates.json"), true);
    return is_array($data) ? $data : [];
}

/** Lock the provider directory because each atomic write replaces the rates file. */
function updateCache(string $provider, callable $merge): bool
{
    $dir = cacheDirectory($provider);
    if (!$dir || !createDir($dir)) {
        return false;
    }
    $lock = @fopen($dir, 'r');
    if (!$lock) {
        return false;
    }
    try {
        return @flock($lock, LOCK_EX) && writeCache($provider, $merge(readCache($provider)));
    } finally {
        fclose($lock);
    }
}

/** A cancelled Script Filter must never leave a partially written cache file. */
function writeCache(string $provider, array $data): bool
{
    $dir = cacheDirectory($provider);
    if (!$dir || !createDir($dir)) {
        return false;
    }
    $json = json_encode($data);
    $temp = $dir . '/rates-' . bin2hex(random_bytes(8)) . '.tmp';
    if ($json !== false && @file_put_contents($temp, $json) === strlen($json) && @rename($temp, "$dir/rates.json")) {
        return true;
    }
    @unlink($temp);
    return false;
}

function emptyCacheDirectory(): bool
{
    $dir = getDataPath('cache');
    if (!$dir || is_link($dir)) {
        return false;
    }
    if (!file_exists($dir)) {
        return true;
    }
    if (!is_dir($dir) || !is_readable($dir)) {
        return false;
    }
    try {
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($files as $file) {
            $path = $file->getPathname();
            $deleted = $file->isLink() || !$file->isDir() ? @unlink($path) : @rmdir($path);
            if (!$deleted) {
                return false;
            }
        }
    } catch (\UnexpectedValueException) {
        return false;
    }
    return true;
}
