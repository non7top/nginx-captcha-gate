<?php

declare(strict_types=1);

namespace Gate\Tests\E2E;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BitrixAdminTest extends TestCase
{
    private const HTTPS = 'https://nginx:8443';
    private const HTTP = 'http://nginx:8080';

    /** @return array{status:int,headers:string,body:string} */
    private function request(string $url, string $header = '', ?string $post = null, string $host = 'bitrix.test'): array
    {
        $http = ['follow_location' => 0, 'ignore_errors' => true, 'header' => "Host: $host\r\n" . $header];
        if ($post !== null) {
            $http['method'] = 'POST';
            $http['header'] .= "Content-Type: application/x-www-form-urlencoded\r\n";
            $http['content'] = $post;
        }
        $body = file_get_contents($url, false, stream_context_create([
            'http' => $http,
            // throwaway self-signed certificate made by `make certs`
            'ssl' => ['verify_peer' => false, 'verify_peer_name' => false],
        ]));
        $this->assertNotFalse($body);
        preg_match('#^HTTP/\S+\s+(\d{3})#', $http_response_header[0], $m);

        return ['status' => (int) $m[1], 'headers' => implode("\n", $http_response_header), 'body' => $body];
    }

    /** @return array<string,array{string}> */
    public static function adminPaths(): array
    {
        return [
            'index' => ['/bitrix/admin/'],
            'php' => ['/bitrix/admin/user_admin.php?lang=ru'],
            'static extension' => ['/bitrix/admin/x.js'],
            'double slash' => ['//bitrix//admin/index.php'],
            'encoded' => ['/bitrix/%61dmin/index.php'],
            'dot segments' => ['/upload/../bitrix/admin/index.php'],
        ];
    }

    #[DataProvider('adminPaths')]
    public function testAdminIsGated(string $path): void
    {
        $res = $this->request(self::HTTPS . $path);

        $this->assertSame(302, $res['status']);
        $this->assertStringContainsString('Location: /captcha/?p=&r=', $res['headers']);
    }

    public function testSolvedCaptchaReachesBackend(): void
    {
        $solved = $this->request(self::HTTPS . '/captcha/', post: 'r=/bitrix/admin/&captcha_answer=let-me-in');
        $this->assertSame(302, $solved['status']);
        preg_match_all('/^Set-Cookie: (gate_\w+=[^;]+)/mi', $solved['headers'], $m);

        $res = $this->request(self::HTTPS . '/bitrix/admin/', 'Cookie: ' . implode('; ', $m[1]) . "\r\n");

        $this->assertSame(200, $res['status']);
        $this->assertSame("backend /bitrix/admin/\n", $res['body']);
    }

    /** @return string Cookie header of a pass solved for the given captcha choice */
    private function solve(string $choice): string
    {
        $solved = $this->request(self::HTTPS . '/captcha/', post: "p=$choice&r=/&captcha_answer=let-me-in");
        $this->assertSame(302, $solved['status']);
        preg_match_all('/^Set-Cookie: (gate_\w+=[^;]+)/mi', $solved['headers'], $m);

        return 'Cookie: ' . implode('; ', $m[1]) . "\r\n";
    }

    public function testPassOpensOnlyTheCaptchaItWasSolvedFor(): void
    {
        $default = $this->solve('');
        $static = $this->solve('static');

        $this->assertSame(200, $this->request(self::HTTPS . '/office/', $static)['status']);
        $this->assertSame(302, $this->request(self::HTTPS . '/office/', $default)['status']);
        $this->assertSame(302, $this->request(self::HTTPS . '/bitrix/admin/', $static)['status']);
    }

    public function testPassOpensOnlyTheHostItWasSolvedOn(): void
    {
        $cookie = $this->solve('');
        $url = self::HTTPS . '/bitrix/admin/';

        $this->assertSame(200, $this->request($url, $cookie, host: 'BITRIX.test:8443')['status']);
        $this->assertSame(302, $this->request($url, $cookie, host: 'alias.test')['status']);
    }

    public function testLocationPicksItsCaptcha(): void
    {
        $res = $this->request(self::HTTPS . '/office/?a=1');
        $this->assertStringContainsString('Location: /captcha/?p=static&r=/office/?a=1', $res['headers']);

        $page = $this->request(self::HTTPS . '/captcha/?p=turnstile&r=/');
        $this->assertStringContainsString('class="cf-turnstile" data-sitekey="dev-sitekey"', $page['body']);
        $this->assertStringContainsString('name="p" value="turnstile"', $page['body']);
    }

    public function testPlainHttpIsSentToHttps(): void
    {
        $res = $this->request(self::HTTP . '/bitrix/admin/');

        $this->assertSame(301, $res['status']);
        $this->assertStringContainsString('Location: https://bitrix.test/bitrix/admin/', $res['headers']);
    }

    public function testRestOfSiteAndOptedIn1cExchangeAreOpen(): void
    {
        foreach (['/', '/bitrix/templates/a.css', '/bitrix/admin/1c_exchange.php?type=catalog'] as $path) {
            $this->assertSame(200, $this->request(self::HTTPS . $path)['status'], $path);
        }
    }
}
