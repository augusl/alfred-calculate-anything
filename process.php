<?php

use Workflow\CalculateAnything;

ini_set('display_errors', 'stderr');
error_reporting(E_ALL);
require_once __DIR__ . '/autoload.php';

if (PHP_VERSION_ID < 80300 || !function_exists('mb_strtolower')) {
    $message = \Alfred\getTranslation('general')['runtime'];
    echo json_encode(['items' => [['title' => $message, 'subtitle' => 'brew install php', 'valid' => false]]], JSON_UNESCAPED_UNICODE);
    return;
}

// Also support the original PHP include contract used by older Script Filters.
$action ??= $argv[1] ?? '';
$query ??= $argv[2] ?? '';

if ($action === 'len' || $action === 'count') {
    // Measure Alfred's literal argument before the calculator normalizes text and spaces.
    $length = (string) ($action === 'len' ? strlen($query) : mb_strlen($query, 'UTF-8'));
    $items = $query === '' ? [] : [
        ['title' => $query, 'subtitle' => $length, 'arg' => $length, 'valid' => true],
    ];
} else {
    $workflow = new CalculateAnything($query);
    try {
        $items = match ($action) {
            'vat' => $workflow->processVat(),
            'time' => $workflow->processTime(),
            'color' => $workflow->processColor(),
            default => $workflow->processQuery(),
        };
    } catch (OverflowException) {
        $items = [['title' => $workflow->getText('overflow'), 'valid' => false]];
    }
}
$response = [];
if (isset($items['rerun'])) {
    $response['rerun'] = $items['rerun'];
    $response['variables'] = ['rerun' => '1'];
    unset($items['rerun']);
}
$response['items'] = array_values($items);
echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
