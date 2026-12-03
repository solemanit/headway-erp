<?php

namespace App\Services\Auth;

/**
 * Lightweight, dependency-free user agent classification used to describe
 * sessions and login activity ("Chrome on Windows"). It only recognises the
 * mainstream browsers/platforms; anything else is reported as null.
 */
class UserAgentParser
{
    /**
     * Ordered: more specific tokens first (Edge/Opera/Samsung ship "Chrome" and "Safari" tokens too).
     *
     * @var array<string, string>
     */
    private const array BROWSERS = [
        '/\bEdg(?:e|A|iOS)?\//i' => 'Edge',
        '/\b(?:OPR|Opera)\//i' => 'Opera',
        '/\bSamsungBrowser\//i' => 'Samsung Internet',
        '/\bYaBrowser\//i' => 'Yandex Browser',
        '/\bVivaldi\//i' => 'Vivaldi',
        '/\b(?:Firefox|FxiOS)\//i' => 'Firefox',
        '/\b(?:Chrome|CriOS|Chromium)\//i' => 'Chrome',
        '/\bVersion\/[\d.]+.*Safari\//i' => 'Safari',
        '/\b(?:MSIE |Trident\/)/i' => 'Internet Explorer',
        '/\bPostmanRuntime\//i' => 'Postman',
        '/\bcurl\//i' => 'curl',
    ];

    /** @var array<string, string> */
    private const array PLATFORMS = [
        '/\b(?:iPhone|iPod)\b/i' => 'iOS',
        '/\biPad\b/i' => 'iPadOS',
        '/\bAndroid\b/i' => 'Android',
        '/\bCrOS\b/i' => 'ChromeOS',
        '/\bWindows\b/i' => 'Windows',
        '/\b(?:Macintosh|Mac OS X)\b/i' => 'macOS',
        '/\bLinux\b/i' => 'Linux',
    ];

    /**
     * @return array{browser: string|null, platform: string|null, device: 'desktop'|'mobile'|'tablet'|'unknown'}
     */
    public function parse(?string $userAgent): array
    {
        $userAgent = trim((string) $userAgent);

        if ($userAgent === '') {
            return ['browser' => null, 'platform' => null, 'device' => 'unknown'];
        }

        return [
            'browser' => $this->match(self::BROWSERS, $userAgent),
            'platform' => $this->match(self::PLATFORMS, $userAgent),
            'device' => $this->device($userAgent),
        ];
    }

    /** Human description, e.g. "Chrome on Windows". */
    public function describe(?string $userAgent): ?string
    {
        ['browser' => $browser, 'platform' => $platform] = $this->parse($userAgent);

        return match (true) {
            $browser !== null && $platform !== null => "{$browser} on {$platform}",
            default => $browser ?? $platform,
        };
    }

    /** @param  array<string, string>  $patterns */
    private function match(array $patterns, string $userAgent): ?string
    {
        foreach ($patterns as $pattern => $name) {
            if (preg_match($pattern, $userAgent) === 1) {
                return $name;
            }
        }

        return null;
    }

    /** @return 'desktop'|'mobile'|'tablet' */
    private function device(string $userAgent): string
    {
        if (preg_match('/\b(?:iPad|Tablet)\b/i', $userAgent) === 1
            || (preg_match('/\bAndroid\b/i', $userAgent) === 1 && preg_match('/\bMobile\b/i', $userAgent) !== 1)) {
            return 'tablet';
        }

        if (preg_match('/\b(?:Mobile|iPhone|iPod|Android|Windows Phone)\b/i', $userAgent) === 1) {
            return 'mobile';
        }

        return 'desktop';
    }
}
