<?php

declare(strict_types=1);

namespace Gate\Tests\E2E;

use PHPUnit\Framework\TestCase;

final class GateFlowTest extends TestCase
{
    private const BASE = 'http://nginx:8080';

    /**
     * @param array<string,string> $cookies
     * @param array<string,string>|null $form
     * @return array{status:int,headers:list<string>,body:string}
     */
    private function request(string $path, array $cookies = [], ?array $form = null): array
    {
        $header = '';
        if ($cookies !== []) {
            $pairs = [];
            foreach ($cookies as $k => $v) {
                $pairs[] = "$k=$v";
            }
            $header .= 'Cookie: ' . implode('; ', $pairs) . "\r\n";
        }
        $http = ['follow_location' => 0, 'ignore_errors' => true];
        if ($form !== null) {
            $http['method'] = 'POST';
            $header .= "Content-Type: application/x-www-form-urlencoded\r\n";
            $http['content'] = http_build_query($form);
        }
        $http['header'] = $header;

        $body = file_get_contents(self::BASE . $path, false, stream_context_create(['http' => $http]));
        $this->assertNotFalse($body, "request to $path failed");

        $status = 0;
        $headers = [];
        foreach ($http_response_header as $line) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) {
                $status = (int) $m[1];
            } else {
                $headers[] = $line;
            }
        }

        return ['status' => $status, 'headers' => $headers, 'body' => $body];
    }

    /**
     * @param list<string> $headers
     * @return array<string,string>
     */
    private function cookiesFrom(array $headers): array
    {
        $cookies = [];
        foreach ($headers as $h) {
            if (preg_match('/^Set-Cookie:\s*([^=]+)=([^;]*)/i', $h, $m)) {
                $cookies[$m[1]] = $m[2];
            }
        }

        return $cookies;
    }

    /** @param list<string> $headers */
    private function location(array $headers): ?string
    {
        foreach ($headers as $h) {
            if (stripos($h, 'Location:') === 0) {
                return trim(substr($h, 9));
            }
        }

        return null;
    }

    /** @return array<string,string> */
    private function passCookies(): array
    {
        $res = $this->request('/captcha/', form: ['r' => '/admin/', 'captcha_answer' => 'let-me-in']);
        $this->assertSame(302, $res['status']);

        return $this->cookiesFrom($res['headers']);
    }

    public function testProtectedPathRedirectsToChallengeThatRendersForm(): void
    {
        $res = $this->request('/admin/?tab=1');

        $this->assertSame(302, $res['status']);
        $this->assertSame('/captcha/?p=&r=/admin/?tab=1', $this->location($res['headers']));

        $page = $this->request('/captcha/?r=/admin/?tab=1');
        $this->assertSame(200, $page['status']);
        $this->assertStringContainsString('name="captcha_answer"', $page['body']);
        $this->assertStringContainsString('value="/admin/?tab=1"', $page['body']);
    }

    public function testWrongAnswerIsRejected(): void
    {
        $res = $this->request('/captcha/', form: ['r' => '/admin/', 'captcha_answer' => 'wrong']);

        $this->assertSame(403, $res['status']);
        $this->assertSame([], $this->cookiesFrom($res['headers']));
    }

    public function testPhpIssuedCookieIsAcceptedByNginxSecureLink(): void
    {
        $cookies = $this->passCookies();
        $this->assertArrayHasKey('gate_sig', $cookies);
        $this->assertArrayHasKey('gate_exp', $cookies);

        $res = $this->request('/admin/', $cookies);

        $this->assertSame(200, $res['status']);
        $this->assertStringContainsString('protected-admin-area', $res['body']);
    }

    public function testTamperedCookiesAreRejected(): void
    {
        $cookies = $this->passCookies();

        $badSig = $cookies;
        $badSig['gate_sig'] = str_repeat('A', 22);
        $this->assertSame(302, $this->request('/admin/', $badSig)['status']);

        $badExp = $cookies;
        $badExp['gate_exp'] = (string) ((int) $cookies['gate_exp'] + 1000);
        $this->assertSame(302, $this->request('/admin/', $badExp)['status']);

        $this->assertSame(302, $this->request('/admin/', ['gate_sig' => $cookies['gate_sig']])['status']);
    }

    public function testExpiredCookieIsRejectedByNginx(): void
    {
        $secret = 'dev-only-secret';
        $ip = gethostbyname(gethostname());
        // the unexpired one proves the recipe, so the 302 is about expiry
        foreach ([60 => 200, -10 => 302] as $offset => $status) {
            $exp = time() + $offset;
            $sig = rtrim(strtr(base64_encode(md5("$exp$ip nginx  $secret", true)), '+/', '-_'), '=');
            $res = $this->request('/admin/', ['gate_sig' => $sig, 'gate_exp' => (string) $exp]);

            $this->assertSame($status, $res['status']);
        }
    }

    public function testOffSiteReturnPathIsNotFollowed(): void
    {
        $res = $this->request('/captcha/', form: ['r' => '//evil.example/', 'captcha_answer' => 'let-me-in']);

        $this->assertSame('/', $this->location($res['headers']));
    }
}
