<?php

declare(strict_types=1);

namespace Gate\Tests\Unit;

use Gate\GateCookie;
use PHPUnit\Framework\TestCase;

final class GateCookieTest extends TestCase
{
    public function testSignatureIsUnpaddedBase64Url(): void
    {
        $sig = (new GateCookie('s3cret', 60, 'example.com'))->sign(2000000000, '203.0.113.7');

        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{22}$/', $sig);
    }

    public function testSignatureMatchesNginxSecureLinkRecipe(): void
    {
        $expected = rtrim(strtr(base64_encode(md5('2000000000203.0.113.7 example.com  s3cret', true)), '+/', '-_'), '=');

        $this->assertSame($expected, (new GateCookie('s3cret', 60, 'example.com'))->sign(2000000000, '203.0.113.7'));
    }

    public function testIssuedCookieVerifies(): void
    {
        $cookie = new GateCookie('s3cret', 60, 'example.com');
        $pass = $cookie->issue('203.0.113.7', 1000);

        $this->assertSame(1060, $pass['exp']);
        $this->assertTrue($cookie->verify($pass['sig'], $pass['exp'], '203.0.113.7', 1059));
    }

    public function testRejectsExpiredWrongIpWrongSecretAndTampering(): void
    {
        $cookie = new GateCookie('s3cret', 60, 'example.com');
        $pass = $cookie->issue('203.0.113.7', 1000);

        $this->assertFalse($cookie->verify($pass['sig'], $pass['exp'], '203.0.113.7', 1060));
        $this->assertFalse($cookie->verify($pass['sig'], $pass['exp'], '203.0.113.8', 1000));
        $this->assertFalse($cookie->verify($pass['sig'], $pass['exp'] + 1, '203.0.113.7', 1000));
        $this->assertFalse((new GateCookie('other', 60, 'example.com'))->verify($pass['sig'], $pass['exp'], '203.0.113.7', 1000));
    }

    public function testPassIsBoundToItsCaptchaChoice(): void
    {
        $pass = (new GateCookie('s3cret', 60, 'example.com', 'hcaptcha'))->issue('203.0.113.7', 1000);

        foreach (['', 'turnstile'] as $other) {
            $cookie = new GateCookie('s3cret', 60, 'example.com', $other);
            $this->assertFalse($cookie->verify($pass['sig'], $pass['exp'], '203.0.113.7', 1000), $other);
        }
    }

    public function testPassIsBoundToItsHost(): void
    {
        $pass = (new GateCookie('s3cret', 60, 'example.com'))->issue('203.0.113.7', 1000);
        $other = new GateCookie('s3cret', 60, 'other.example');

        $this->assertFalse($other->verify($pass['sig'], $pass['exp'], '203.0.113.7', 1000));
    }

    public function testMissingHostIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new GateCookie('s3cret', 60, '');
    }

    public function testEmptySecretIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new GateCookie('', 60, 'example.com');
    }
}
