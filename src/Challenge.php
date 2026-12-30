<?php

declare(strict_types=1);

namespace Gate;

use Gate\Provider\CaptchaProvider;

final class Challenge
{
    public function __construct(
        private readonly CaptchaProvider $provider,
        private readonly GateCookie $cookie,
        private readonly bool $secureCookie,
    ) {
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

        $body = '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Security check</title></head><body>'
            . '<h1>Security check</h1>' . $message
            . '<form method="post" action="/captcha/">'
            . '<input type="hidden" name="r" value="' . $e($return) . '">'
            . $this->provider->widgetHtml()
            . '<p><button type="submit">Continue</button></p></form></body></html>';

        return [
            'status' => $status,
            'headers' => ['Content-Type: text/html; charset=utf-8', 'Cache-Control: no-store'],
            'body' => $body,
        ];
    }
}
