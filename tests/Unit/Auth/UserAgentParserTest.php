<?php

namespace Tests\Unit\Auth;

use App\Services\Auth\UserAgentParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class UserAgentParserTest extends TestCase
{
    /** @return array<string, array{string, string|null, string|null, string}> */
    public static function agents(): array
    {
        return [
            'chrome windows' => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36', 'Chrome', 'Windows', 'desktop'],
            'edge windows' => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36 Edg/131.0.2903.70', 'Edge', 'Windows', 'desktop'],
            'opera' => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/129.0.0.0 Safari/537.36 OPR/115.0.0.0', 'Opera', 'Windows', 'desktop'],
            'firefox linux' => ['Mozilla/5.0 (X11; Ubuntu; Linux x86_64; rv:133.0) Gecko/20100101 Firefox/133.0', 'Firefox', 'Linux', 'desktop'],
            'safari mac' => ['Mozilla/5.0 (Macintosh; Intel Mac OS X 14_5) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Safari/605.1.15', 'Safari', 'macOS', 'desktop'],
            'safari iphone' => ['Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1', 'Safari', 'iOS', 'mobile'],
            'chrome iphone' => ['Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) CriOS/131.0.6778.73 Mobile/15E148 Safari/604.1', 'Chrome', 'iOS', 'mobile'],
            'ipad' => ['Mozilla/5.0 (iPad; CPU OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1', 'Safari', 'iPadOS', 'tablet'],
            'samsung android phone' => ['Mozilla/5.0 (Linux; Android 14; SM-S918B) AppleWebKit/537.36 (KHTML, like Gecko) SamsungBrowser/26.0 Chrome/122.0.0.0 Mobile Safari/537.36', 'Samsung Internet', 'Android', 'mobile'],
            'android tablet' => ['Mozilla/5.0 (Linux; Android 13; SM-X700) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36', 'Chrome', 'Android', 'tablet'],
            'chromebook' => ['Mozilla/5.0 (X11; CrOS x86_64 14541.0.0) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36', 'Chrome', 'ChromeOS', 'desktop'],
            'curl' => ['curl/8.7.1', 'curl', null, 'desktop'],
            'postman' => ['PostmanRuntime/7.42.0', 'Postman', null, 'desktop'],
            'unknown' => ['SomeBot/1.0', null, null, 'desktop'],
        ];
    }

    #[DataProvider('agents')]
    public function test_parses_browser_platform_and_device(string $agent, ?string $browser, ?string $platform, string $device): void
    {
        $this->assertSame(
            ['browser' => $browser, 'platform' => $platform, 'device' => $device],
            (new UserAgentParser)->parse($agent),
        );
    }

    public function test_empty_user_agent(): void
    {
        $parser = new UserAgentParser;

        $this->assertSame(['browser' => null, 'platform' => null, 'device' => 'unknown'], $parser->parse(null));
        $this->assertSame(['browser' => null, 'platform' => null, 'device' => 'unknown'], $parser->parse('   '));
        $this->assertNull($parser->describe(null));
    }

    public function test_describe(): void
    {
        $parser = new UserAgentParser;

        $this->assertSame('Firefox on Linux', $parser->describe('Mozilla/5.0 (X11; Linux x86_64; rv:133.0) Gecko/20100101 Firefox/133.0'));
        $this->assertSame('curl', $parser->describe('curl/8.7.1'));
    }
}
