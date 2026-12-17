<?php

namespace Workflow\Tools;

use InvalidArgumentException;

class Color extends Calculator
{
    protected const SECTION = 'color';
    private const TARGETS = ['hex', 'rgb', 'hsl', 'hwb', 'hsv', 'cmyk', 'yuv', 'xyz', 'lab'];
    private const WHITE = [0.95047, 1, 1.08883]; // D65, as in the original CIELAB converter

    public function processQuery(): array
    {
        $words = $this->wordPattern();
        $pattern = "~^(#[a-f0-9]+|[a-z]+\\([^()]*\\)) *;? *(?:(?:$words)? *([a-z]+))?$~uD";
        if (!preg_match($pattern, $this->query, $match)) {
            return $this->invalid($this->lang['invalid']);
        }
        try {
            [$source, $rgb, $alpha] = $this->parse($match[1]);
            $targets = isset($match[2]) ? [$match[2]] : array_diff(self::TARGETS, [$source]);
            $items = [];
            foreach ($targets as $target) {
                $value = $this->format($target, $rgb, $alpha);
                $items[] = ['title' => $value, 'arg' => $value, 'subtitle' => $this->workflow->getText('action_copy')];
            }
            return $items;
        } catch (InvalidArgumentException) {
            return $this->invalid($this->lang['invalid']);
        }
    }

    /** Use sRGB channels in [0,1]. Null alpha indicates the input had no alpha component. */
    private function parse(string $input): array
    {
        if ($input[0] === '#') {
            return $this->hex(substr($input, 1));
        }
        [$type, $text] = explode('(', rtrim($input, ')'), 2);
        $text = trim($text);
        if ($type === 'color' && str_starts_with($text, 'xyz ')) {
            $type = 'xyz';
            $text = substr($text, 4);
        }
        [$channels, $alpha] = $this->channels($type, $text);
        $type = ['rgba' => 'rgb', 'hsla' => 'hsl', 'hsb' => 'hsv', 'cielab' => 'lab'][$type] ?? $type;
        $rgb = match ($type) {
            'rgb' => array_map(fn($part) => $this->channel($part, 255), $channels),
            'hsl', 'hsv', 'hwb' => $this->fromHue($type, $channels),
            'cmyk' => $this->fromCmyk($channels),
            'yuv' => $this->fromYuv($channels),
            'xyz' => $this->fromXyz(array_map(fn($part) => $this->number($part), $channels)),
            'lab' => $this->fromLab($channels),
            default => throw new InvalidArgumentException(),
        };
        return [$type, $rgb, $alpha];
    }

    private function channels(string $type, string $text): array
    {
        $parts = explode('/', $text, 2);
        $channels = preg_split('/ *, *| +/', trim($parts[0]));
        $count = $type === 'cmyk' ? 4 : 3;
        $opacity = $parts[1] ?? (count($channels) === $count + 1 ? array_pop($channels) : null);
        if (count($channels) !== $count || (in_array($type, ['rgba', 'hsla'], true) && $opacity === null)) {
            throw new InvalidArgumentException();
        }
        return [$channels, $opacity === null ? null : $this->channel(trim($opacity), 1)];
    }

    private function hex(string $text): array
    {
        if (!in_array(strlen($text), [3, 4, 6, 8], true)) {
            throw new InvalidArgumentException();
        }
        if (strlen($text) < 5) {
            $text = preg_replace('/(.)/', '$1$1', $text);
        }
        $channels = array_map(static fn($part) => hexdec($part) / 255, str_split($text, 2));
        return ['hex', array_slice($channels, 0, 3), $channels[3] ?? null];
    }

    private function number(string $value): float
    {
        if (!is_numeric($value) || abs((float) $value) > 1e6) {
            throw new InvalidArgumentException();
        }
        return (float) $value;
    }

    private function channel(string $input, int $scale = 100): float
    {
        $value = str_ends_with($input, '%')
            ? $this->number(substr($input, 0, -1)) / 100
            : $this->number($input) / $scale;
        if ($value < 0 || $value > 1) {
            throw new InvalidArgumentException();
        }
        return $value;
    }

    /** @param 'hsl'|'hsv'|'hwb' $type */
    private function fromHue(string $type, array $channels): array
    {
        $angle = $this->number(preg_replace('/deg$/', '', $channels[0]));
        $sector = fmod(fmod($angle, 360) + 360, 360) / 60;
        $sat = $this->channel($channels[1]);
        $level = $this->channel($channels[2]);
        if ($type === 'hwb' && $sat + $level >= 1) {
            return array_fill(0, 3, $sat / ($sat + $level));
        }
        [$chroma, $offset] = match ($type) {
            'hwb' => [1 - $sat - $level, $sat],
            'hsv' => [$level * $sat, $level * (1 - $sat)],
            'hsl' => [2 * min($level, 1 - $level) * $sat, $level - min($level, 1 - $level) * $sat],
        };
        $middle = $chroma * (1 - abs(fmod($sector, 2) - 1));
        $rgb = match ((int) $sector) {
            0 => [$chroma, $middle, 0],
            1 => [$middle, $chroma, 0],
            2 => [0, $chroma, $middle],
            3 => [0, $middle, $chroma],
            4 => [$middle, 0, $chroma],
            default => [$chroma, 0, $middle],
        };
        return array_map(static fn($part) => $offset + $part, $rgb);
    }

    private function fromCmyk(array $channels): array
    {
        $black = $this->channel(array_pop($channels));
        return array_map(fn($part) => (1 - $this->channel($part)) * (1 - $black), $channels);
    }

    private function fromYuv(array $channels): array
    {
        [$luma, $blueDiff, $redDiff] = array_map(fn($part) => $this->channel($part, 255), $channels);
        $blue = $luma + ($blueDiff - 0.5) / 0.564;
        $red = $luma + ($redDiff - 0.5) / 0.713;
        $green = ($luma - 0.299 * $red - 0.114 * $blue) / 0.587;
        return array_map([$this, 'clamp'], [$red, $green, $blue]);
    }

    private function clamp(float $value): float
    {
        return max(0, min(1, $value));
    }

    private function fromLab(array $channels): array
    {
        $mid = ($this->channel($channels[0]) * 100 + 16) / 116;
        $components = [$mid + $this->number($channels[1]) / 500, $mid, $mid - $this->number($channels[2]) / 200];
        $xyz = array_map(static function ($part, $white) {
            return $white * ($part > 6 / 29 ? $part ** 3 : 3 * (6 / 29) ** 2 * ($part - 4 / 29));
        }, $components, self::WHITE);
        return $this->fromXyz($xyz);
    }

    private function fromXyz(array $xyz): array
    {
        [$first, $second, $third] = $xyz;
        $linear = [
            3.2404542 * $first - 1.5371385 * $second - 0.4985314 * $third,
            -0.9692660 * $first + 1.8760108 * $second + 0.0415560 * $third,
            0.0556434 * $first - 0.2040259 * $second + 1.0572252 * $third,
        ];
        return array_map(fn($part) => $this->clamp($part <= 0.0031308
            ? 12.92 * $part : 1.055 * $part ** (1 / 2.4) - 0.055), $linear);
    }

    private function xyz(array $rgb): array
    {
        [$red, $green, $blue] = array_map(static fn($part) => $part <= 0.04045
            ? $part / 12.92 : (($part + 0.055) / 1.055) ** 2.4, $rgb);
        return [
            0.4124564 * $red + 0.3575761 * $green + 0.1804375 * $blue,
            0.2126729 * $red + 0.7151522 * $green + 0.0721750 * $blue,
            0.0193339 * $red + 0.1191920 * $green + 0.9503041 * $blue,
        ];
    }

    private function format(string $target, array $rgb, ?float $alpha): string
    {
        $bytes = array_map(static fn($part) => (int) round(255 * $part), $rgb);
        $opacity = $alpha === null ? '' : ' / ' . round($alpha, 4);
        return match ($target) {
            'hex' => sprintf('#%02x%02x%02x', ...$bytes) . ($alpha === null ? '' : sprintf('%02x', (int) round($alpha * 255))),
            'rgb', 'rgba' => $this->rgbString($bytes, $target === 'rgba' ? $alpha ?? 1 : $alpha),
            'hsl', 'hsla', 'hwb', 'hsv', 'hsb' => $this->hueString($rgb, $target, $alpha),
            'cmyk' => $this->cmykString($rgb, $opacity),
            'yuv' => $this->yuvString($rgb, $opacity),
            'xyz' => 'color(xyz ' . implode(' ', array_map(static fn($part) => round($part, 6), $this->xyz($rgb))) . $opacity . ')',
            'lab', 'cielab' => $this->labString($rgb, $opacity),
            default => throw new InvalidArgumentException(),
        };
    }

    private function rgbString(array $bytes, ?float $alpha): string
    {
        $text = implode(', ', $bytes);
        return $alpha === null ? "rgb($text)" : "rgba($text, " . round($alpha, 4) . ')';
    }

    private function hueString(array $rgb, string $type, ?float $alpha): string
    {
        [$red, $green, $blue] = $rgb;
        $max = max($rgb);
        $min = min($rgb);
        $delta = $max - $min;
        $light = ($max + $min) / 2;
        $hue = match (true) {
            $delta < 1e-10 => 0,
            $max === $red => ($green - $blue) / $delta,
            $max === $green => 2 + ($blue - $red) / $delta,
            default => 4 + ($red - $green) / $delta,
        };
        $hue = round(fmod(60 * $hue + 360, 360), 2);
        [$sat, $level] = match ($type) {
            'hwb' => [$min, 1 - $max],
            'hsl', 'hsla' => [$delta < 1e-10 ? 0 : $delta / (1 - abs(2 * $light - 1)), $light],
            default => [$max == 0 ? 0 : $delta / $max, $max],
        };
        $text = implode($type === 'hwb' ? ' ' : ', ', [$hue, round($sat * 100, 2) . '%', round($level * 100, 2) . '%']);
        if ($type === 'hsla' || ($type === 'hsl' && $alpha !== null)) {
            return "hsla($text, " . round($alpha ?? 1, 4) . ')';
        }
        return "$type($text" . ($alpha === null ? '' : ' / ' . round($alpha, 4)) . ')';
    }

    private function cmykString(array $rgb, string $opacity): string
    {
        $max = max($rgb);
        $parts = array_map(static fn($value) => $max == 0 ? 0 : (1 - $value / $max), $rgb);
        $parts[] = 1 - $max;
        return 'cmyk(' . implode(', ', array_map(static fn($value) => round($value * 100, 2) . '%', $parts)) . $opacity . ')';
    }

    private function yuvString(array $rgb, string $opacity): string
    {
        [$red, $green, $blue] = $rgb;
        $luma = 0.299 * $red + 0.587 * $green + 0.114 * $blue;
        $parts = [$luma, ($blue - $luma) * 0.564 + 0.5, ($red - $luma) * 0.713 + 0.5];
        return 'yuv(' . implode(', ', array_map(fn($part) => round(255 * $this->clamp($part), 3), $parts)) . $opacity . ')';
    }

    private function labString(array $rgb, string $opacity): string
    {
        [$first, $second, $third] = array_map(static function ($part, $white) {
            $value = $part / $white;
            return $value > (6 / 29) ** 3 ? $value ** (1 / 3) : $value / (3 * (6 / 29) ** 2) + 4 / 29;
        }, $this->xyz($rgb), self::WHITE);
        $light = round(116 * $second - 16, 2);
        $greenRed = round(500 * ($first - $second), 2);
        $blueYellow = round(200 * ($second - $third), 2);
        return "lab($light% $greenRed $blueYellow$opacity)";
    }
}
