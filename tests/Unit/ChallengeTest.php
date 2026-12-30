<?php

declare(strict_types=1);

namespace Gate\Tests\Unit;

use Gate\Challenge;
use Gate\GateCookie;
use Gate\Provider\StaticAnswer;
use PHPUnit\Framework\TestCase;

final class ChallengeTest extends TestCase
{
    private function challenge(bool $secure = false): Challenge
    {
        return new Challenge(new StaticAnswer('open'), new GateCookie('s3cret', 3600, 'example.com'), $secure);
    }

    /** @param list<string> $headers */
    private function header(array $headers, string $prefix): ?string
    {
        foreach ($headers as $h) {
            if (str_starts_with($h, $prefix)) {
                return $h;
            }
        }

        return null;
    }

    public function testGetRendersFormWithEscapedReturnPath(): void
    {
        $res = $this->challenge()->handle([
            'REQUEST_METHOD' => 'GET',
            'REMOTE_ADDR' => '203.0.113.7',
            'QUERY_STRING' => 'r=/admin/?a="><script>',
        ], [], 1000);

        $this->assertSame(200, $res['status']);
        $this->assertStringContainsString('name="captcha_answer"', $res['body']);
        $this->assertStringNotContainsString('<script>', $res['body']);
    }

    public function testWrongAnswerIs403WithoutCookies(): void
    {
        $res = $this->challenge()->handle(
            ['REQUEST_METHOD' => 'POST', 'REMOTE_ADDR' => '203.0.113.7'],
            ['r' => '/admin/', 'captcha_answer' => 'nope'],
            1000,
        );

        $this->assertSame(403, $res['status']);
        $this->assertNull($this->header($res['headers'], 'Set-Cookie'));
    }

    public function testCorrectAnswerSetsVerifiableCookiesAndRedirects(): void
    {
        $res = $this->challenge(true)->handle(
            ['REQUEST_METHOD' => 'POST', 'REMOTE_ADDR' => '203.0.113.7'],
            ['r' => '/admin/?x=1', 'captcha_answer' => 'open'],
            1000,
        );

        $this->assertSame(302, $res['status']);
        $this->assertContains('Location: /admin/?x=1', $res['headers']);

        $sigHeader = $this->header($res['headers'], 'Set-Cookie: gate_sig=');
        $this->assertNotNull($sigHeader);
        $this->assertStringContainsString('HttpOnly', $sigHeader);
        $this->assertStringContainsString('Secure', $sigHeader);
        $this->assertStringContainsString('SameSite=Lax', $sigHeader);
        $this->assertNotNull($this->header($res['headers'], 'Set-Cookie: gate_exp=4600;'));

        preg_match('/gate_sig=([^;]+)/', $sigHeader, $m);
        $this->assertTrue((new GateCookie('s3cret', 3600, 'example.com'))->verify($m[1], 4600, '203.0.113.7', 1000));
    }

    public function testOffSiteReturnPathFallsBackToRoot(): void
    {
        $res = $this->challenge()->handle(
            ['REQUEST_METHOD' => 'POST', 'REMOTE_ADDR' => '203.0.113.7'],
            ['r' => '//evil.example/', 'captcha_answer' => 'open'],
            1000,
        );

        $this->assertContains('Location: /', $res['headers']);
    }
}
