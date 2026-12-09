<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class CaptchaService
{
    private const ALPHABET = 'ABDEFGHJKLMNPQRTUYabdefghjkmnpqrtuy23456789';
    private const TTL_MINUTES = 5;

    public function generate(): array
    {
        $code = '';
        $maxIndex = strlen(self::ALPHABET) - 1;

        for ($i = 0; $i < 6; $i++) {
            $code .= self::ALPHABET[random_int(0, $maxIndex)];
        }

        $captchaId = (string) Str::uuid();
        Cache::put($this->cacheKey($captchaId), $code, now()->addMinutes(self::TTL_MINUTES));

        return [
            'captcha_id' => $captchaId,
            'image' => $this->renderSvgDataUri($code),
            'expires_in' => self::TTL_MINUTES * 60,
        ];
    }

    public function verify(string $captchaId, string $input): bool
    {
        $expected = Cache::pull($this->cacheKey($captchaId));

        if (! is_string($expected) || $expected === '') {
            return false;
        }

        return hash_equals(strtolower($expected), strtolower(trim($input)));
    }

    private function cacheKey(string $captchaId): string
    {
        return "captcha:{$captchaId}";
    }

    private function renderSvgDataUri(string $code): string
    {
        $width = 180;
        $height = 52;
        $palette = ['#0f172a', '#1e3a8a', '#065f46', '#7c2d12', '#4c1d95'];

        $lines = '';
        for ($i = 0; $i < 5; $i++) {
            $x1 = random_int(0, $width);
            $y1 = random_int(0, $height);
            $x2 = random_int(0, $width);
            $y2 = random_int(0, $height);
            $lines .= sprintf(
                '<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#cbd5e1" stroke-width="1.2"/>',
                $x1,
                $y1,
                $x2,
                $y2
            );
        }

        $dots = '';
        for ($i = 0; $i < 18; $i++) {
            $dots .= sprintf(
                '<circle cx="%d" cy="%d" r="1.1" fill="#94a3b8"/>',
                random_int(4, $width - 4),
                random_int(4, $height - 4)
            );
        }

        $chars = '';
        $length = strlen($code);
        for ($i = 0; $i < $length; $i++) {
            $char = htmlspecialchars($code[$i], ENT_QUOTES, 'UTF-8');
            $x = 18 + ($i * 25) + random_int(-2, 2);
            $y = 34 + random_int(-4, 4);
            $angle = random_int(-16, 16);
            $color = $palette[array_rand($palette)];
            $chars .= sprintf(
                '<text x="%d" y="%d" fill="%s" font-family="monospace" font-size="24" font-weight="700" transform="rotate(%d %d %d)">%s</text>',
                $x,
                $y,
                $color,
                $angle,
                $x,
                $y,
                $char
            );
        }

        $svg = sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" width="%d" height="%d" viewBox="0 0 %d %d">'
            .'<rect width="100%%" height="100%%" rx="6" fill="#f8fafc"/>'
            .'%s%s%s</svg>',
            $width,
            $height,
            $width,
            $height,
            $lines,
            $dots,
            $chars
        );

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}
