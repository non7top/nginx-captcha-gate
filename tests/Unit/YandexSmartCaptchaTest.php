<?php

declare(strict_types=1);

namespace Gate\Tests\Unit;

use Gate\Provider\YandexSmartCaptcha;
use PHPUnit\Framework\TestCase;

final class YandexSmartCaptchaTest extends TestCase
{
    private function provider(FakeHttpClient $http, bool $failOpen = false): YandexSmartCaptcha
    {
        return new YandexSmartCaptcha($http, 'site-key', 'server-key', $failOpen);
    }

    public function testOkStatusPassesAndRequestCarriesSecretTokenAndIp(): void
    {
        $http = new FakeHttpClient(200, '{"status":"ok","message":"","host":"example.com"}');

        $this->assertTrue($this->provider($http)->verify(['smart-token' => 'tok'], '203.0.113.7', 'example.com'));
        $this->assertSame(YandexSmartCaptcha::VALIDATE_URL, $http->requests[0]['url']);
        $this->assertSame(
            ['secret' => 'server-key', 'token' => 'tok', 'ip' => '203.0.113.7'],
            $http->requests[0]['fields'],
        );
    }

    public function testTokenSolvedOnAnotherSiteIsRejected(): void
    {
        $http = new FakeHttpClient(200, '{"status":"ok","host":"other.example"}');

        $this->assertFalse($this->provider($http)->verify(['smart-token' => 't'], '1.1.1.1', 'example.com'));
    }

    public function testHostComparisonIgnoresPortAndCase(): void
    {
        $http = new FakeHttpClient(200, '{"status":"ok","host":"Example.com:8443"}');

        $this->assertTrue($this->provider($http)->verify(['smart-token' => 't'], '1.1.1.1', 'example.com'));
    }

    public function testEmptyHostFollowsFailOpenSetting(): void
    {
        $http = new FakeHttpClient(200, '{"status":"ok","host":""}');

        $this->assertFalse($this->provider($http)->verify(['smart-token' => 't'], '1.1.1.1', ''));
        $this->assertTrue($this->provider($http, true)->verify(['smart-token' => 't'], '1.1.1.1', 'example.com'));
    }

    public function testFailedStatusIsRejected(): void
    {
        $http = new FakeHttpClient(200, '{"status":"failed","message":"Invalid or expired Token."}');

        $this->assertFalse($this->provider($http)->verify(['smart-token' => 'tok'], '203.0.113.7', 'example.com'));
    }

    public function testMissingTokenIsRejectedWithoutCallingYandex(): void
    {
        $http = new FakeHttpClient(200, '{"status":"ok"}');

        $this->assertFalse($this->provider($http)->verify([], '203.0.113.7', 'example.com'));
        $this->assertFalse($this->provider($http)->verify(['smart-token' => ''], '203.0.113.7', 'example.com'));
        $this->assertFalse($this->provider($http)->verify(['smart-token' => ['x']], '203.0.113.7', 'example.com'));
        $this->assertSame([], $http->requests);
    }

    public function testGarbageBodyIsRejected(): void
    {
        $this->assertFalse($this->provider(new FakeHttpClient(200, 'not json'))->verify(['smart-token' => 't'], '1.1.1.1', 'example.com'));
    }

    public function testNon200FollowsFailOpenSetting(): void
    {
        $this->assertFalse($this->provider(new FakeHttpClient(503))->verify(['smart-token' => 't'], '1.1.1.1', 'example.com'));
        $this->assertFalse($this->provider(new FakeHttpClient(0))->verify(['smart-token' => 't'], '1.1.1.1', 'example.com'));
        $this->assertTrue($this->provider(new FakeHttpClient(503), true)->verify(['smart-token' => 't'], '1.1.1.1', 'example.com'));
    }

    public function testWidgetEmbedsSiteKeyEscaped(): void
    {
        $provider = new YandexSmartCaptcha(new FakeHttpClient(), 'a"b', 'server-key');

        $this->assertStringContainsString('class="smart-captcha"', $provider->widgetHtml());
        $this->assertStringContainsString('data-sitekey="a&quot;b"', $provider->widgetHtml());
    }

    public function testFromEnvRequiresKeys(): void
    {
        $this->expectException(\RuntimeException::class);

        YandexSmartCaptcha::fromEnv(['YANDEX_SITEKEY' => 'x'], new FakeHttpClient());
    }

    public function testFromEnvReadsOptions(): void
    {
        $http = new FakeHttpClient(503);
        $provider = YandexSmartCaptcha::fromEnv([
            'YANDEX_SITEKEY' => 'x',
            'YANDEX_SERVER_KEY' => 'y',
            'YANDEX_FAIL_OPEN' => '1',
            'YANDEX_TOKEN_FIELD' => 'tk',
        ], $http);

        $this->assertTrue($provider->verify(['tk' => 'v'], '1.1.1.1', 'example.com'));
    }
}
