<?php

declare(strict_types=1);

namespace Gate\Tests\Unit;

use Gate\Provider\HCaptcha;
use Gate\Provider\ReCaptcha;
use Gate\Provider\Turnstile;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SiteverifyTest extends TestCase
{
    /** @return array<string,array{class-string,string}> */
    public static function providers(): array
    {
        return [
            'turnstile' => [Turnstile::class, 'cf-turnstile-response'],
            'hcaptcha' => [HCaptcha::class, 'h-captcha-response'],
            'recaptcha' => [ReCaptcha::class, 'g-recaptcha-response'],
        ];
    }

    #[DataProvider('providers')]
    public function testAcceptsOnlySuccessForTheVisitedHost(string $class, string $field): void
    {
        $cases = [
            [200, '{"success":true,"hostname":"Example.com"}', true],
            [200, '{"success":true,"hostname":"evil.test"}', false],
            [200, '{"success":true,"hostname":"not-provided"}', false],
            [200, '{"success":true}', false],
            [200, '{"success":false,"hostname":"example.com"}', false],
            [500, '{"success":true,"hostname":"example.com"}', false],
            [200, 'garbage', false],
        ];
        foreach ($cases as [$status, $body, $expected]) {
            $provider = new $class(new FakeHttpClient($status, $body), 'site', 'secret');

            $this->assertSame($expected, $provider->verify([$field => 't'], '203.0.113.7', 'example.com:443'), $body);
        }
    }

    #[DataProvider('providers')]
    public function testMissingTokenIsRejectedWithoutACall(string $class, string $field): void
    {
        $http = new FakeHttpClient(200, '{"success":true,"hostname":"example.com"}');

        $this->assertFalse((new $class($http, 'site', 'secret'))->verify([], '203.0.113.7', 'example.com'));
        $this->assertSame([], $http->requests);
    }
}
