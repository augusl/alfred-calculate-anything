<?php

namespace Workflow\Tools;

use Workflow\CalculateAnything;

abstract class Calculator implements CalculatorInterface
{
    protected const SECTION = '';
    protected array $lang;
    protected array $keywords;

    public function __construct(protected CalculateAnything $workflow, protected string $query)
    {
        $this->lang = $workflow->getTranslation(static::SECTION);
        $this->keywords = $workflow->getKeywords(static::SECTION);
    }

    protected function invalid(string $message): array
    {
        return [['title' => $message, 'valid' => false]];
    }

    protected function numberItem(string $value, ?string $title = null): array
    {
        return [
            'title' => $title ?? $value,
            'arg' => $value,
            'subtitle' => $this->workflow->getText('action_copy'),
            'mods' => [
                'cmd' => [
                    'valid' => true,
                    'arg' => $this->workflow->plainNumber($value),
                    'subtitle' => $this->lang['cmd'],
                ],
            ],
        ];
    }

    /** Prefer explicit separators, then try each boundary between multi-word names. */
    protected function pair(string $text, callable $resolve): ?array
    {
        $pair = $this->explicitPair($text, $resolve);
        $offset = 0;
        while ($pair === null && ($offset = strpos($text, ' ', $offset)) !== false) {
            $pair = $this->resolvePair($resolve, substr($text, 0, $offset), substr($text, $offset + 1));
            $offset++;
        }
        return $pair;
    }

    protected function explicitPair(string $text, callable $resolve): ?array
    {
        $words = $this->keywords['stop_words'] ?? [];
        $separators = [];
        foreach ($words as $word) {
            $quoted = preg_quote($word, '~');
            // Leave the space between adjacent words available, e.g. "Kyrgyzstani som till USD".
            $separators[] = preg_match('/^[a-z ]+$/i', $word) ? "(?<= )$quoted(?= )" : $quoted;
        }
        // A currency name can itself contain a separator, e.g. 古巴可兑换比索.
        preg_match_all('~' . implode('|', $separators) . '~u', $text, $matches, PREG_OFFSET_CAPTURE);
        foreach ($matches[0] as [$separator, $offset]) {
            $source = rtrim(substr($text, 0, $offset));
            $target = ltrim(substr($text, $offset + strlen($separator)));
            $pair = $this->resolvePair($resolve, $source, $target);
            if ($pair !== null) {
                return $pair;
            }
        }
        return null;
    }

    private function resolvePair(callable $resolve, string $source, string $target): ?array
    {
        $from = $resolve($source);
        $dest = $from ? $resolve($target) : null;
        return $from && $dest ? [$from, $dest] : null;
    }

    protected function aliases(): array
    {
        $aliases = $this->keywords;
        unset($aliases['stop_words']);
        return $aliases;
    }

    protected function wordPattern(?array $words = null): string
    {
        $words ??= $this->keywords['stop_words'];
        return implode('|', array_map(static fn($word) => preg_quote($word, '~'), $words));
    }

    /** Accept the names shown in the workflow, including both scripts in Chinese mode. */
    protected function translatedNames(): iterable
    {
        $locale = $this->workflow->getSetting('language');
        $languages = match ($locale) {
            'zh_CN', 'zh_TW' => ['zh_CN', 'zh_TW', 'en_EN'],
            'en_EN' => ['en_EN'],
            default => [$locale, 'en_EN'],
        };
        foreach ($languages as $language) {
            yield from \Alfred\loadTranslationsFile($language)[static::SECTION] ?? [];
        }
    }
}
