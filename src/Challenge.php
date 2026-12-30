<?php

declare(strict_types=1);

namespace Gate;

use Gate\Provider\CaptchaProvider;

final class Challenge
{
    private const CSS = ':root{color-scheme:light dark}*{box-sizing:border-box}'
        . 'body{margin:0;min-height:100vh;display:grid;place-items:center;padding:16px;'
        . 'font:16px/1.5 system-ui,sans-serif;background:#f2f3f5;color:#1c1e21}'
        . 'main{width:100%;max-width:400px;padding:24px;background:#fff;border-radius:12px;box-shadow:0 2px 16px #0002}'
        . 'h1{margin:0 0 16px;font-size:20px;text-align:center}.error{color:#c62828;text-align:center}'
        . '.smart-captcha{min-height:100px}input[type=text]{width:100%;padding:8px;font:inherit}'
        . 'button{width:100%;margin-top:16px;padding:10px;font:inherit;border:0;border-radius:8px;'
        . 'background:#2563eb;color:#fff;cursor:pointer}'
        . '@media(prefers-color-scheme:dark){body{background:#16181c;color:#e6e8eb}main{background:#222529}}';

    public function __construct(
        private readonly CaptchaProvider $provider,
        private readonly GateCookie $cookie,
        private readonly bool $secureCookie,
        private readonly string $choice = '',
    ) {
    }

    /**
     * @param array<string,mixed> $server
     * @param array<string,mixed> $post
     */
    public static function choice(array $server, array $post): string
    {
        if (($server['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            return is_string($post['p'] ?? null) ? $post['p'] : '';
        }

        // only ahead of r=, which swallows the rest of the query
        return preg_match('/^p=([a-z]*)&/', (string) ($server['QUERY_STRING'] ?? ''), $m) ? $m[1] : '';
    }

    /**
     * @param array<string,mixed> $server
     * @param array<string,mixed> $post
     * @return array{status:int,headers:list<string>,body:string}
     */
    public function handle(array $server, array $post, int $now): array
    {
        $ip = (string) ($server['REMOTE_ADDR'] ?? '');

        if (($server['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            $return = ReturnPath::sanitize(ReturnPath::fromQueryString((string) ($server['QUERY_STRING'] ?? '')));

            return $this->page(200, $return, null);
        }

        $return = ReturnPath::sanitize(is_string($post['r'] ?? null) ? $post['r'] : null);

        if (!$this->provider->verify($post, $ip, (string) ($server['HTTP_HOST'] ?? ''))) {
            return $this->page(403, $return, 'Verification failed, try again.');
        }

        $pass = $this->cookie->issue($ip, $now);

        return [
            'status' => 302,
            'headers' => [
                'Location: ' . $return,
                $this->setCookie(GateCookie::SIG_COOKIE, $pass['sig'], $pass['exp']),
                $this->setCookie(GateCookie::EXP_COOKIE, (string) $pass['exp'], $pass['exp']),
                'Cache-Control: no-store',
            ],
            'body' => '',
        ];
    }

    private function setCookie(string $name, string $value, int $expires): string
    {
        return sprintf(
            'Set-Cookie: %s=%s; Expires=%s; Path=/; HttpOnly; SameSite=Lax%s',
            $name,
            $value,
            gmdate('D, d M Y H:i:s \G\M\T', $expires),
            $this->secureCookie ? '; Secure' : '',
        );
    }

    /** @return array{status:int,headers:list<string>,body:string} */
    private function page(int $status, string $return, ?string $error): array
    {
        $e = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES);
        $message = $error === null ? '' : '<p class="error">' . $e($error) . '</p>';

        $body = '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>Security check</title><style>' . self::CSS . '</style></head><body>'
            . '<main><h1>Security check</h1>' . $message
            . '<form method="post" action="/captcha/">'
            . '<input type="hidden" name="p" value="' . $e($this->choice) . '">'
            . '<input type="hidden" name="r" value="' . $e($return) . '">'
            . $this->provider->widgetHtml()
            . '<button type="submit">Continue</button></form></main></body></html>';

        return [
            'status' => $status,
            'headers' => ['Content-Type: text/html; charset=utf-8', 'Cache-Control: no-store'],
            'body' => $body,
        ];
    }
}
