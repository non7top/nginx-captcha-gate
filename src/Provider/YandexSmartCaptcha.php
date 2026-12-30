<?php

declare(strict_types=1);

namespace Gate\Provider;

use Gate\Http\HttpClient;

final class YandexSmartCaptcha implements CaptchaProvider
{
    public const VALIDATE_URL = 'https://smartcaptcha.cloud.yandex.ru/validate';

    public function __construct(
        private readonly HttpClient $http,
        private readonly string $siteKey,
        private readonly string $serverKey,
        private readonly bool $failOpen = false,
        private readonly string $tokenField = 'smart-token',
        private readonly string $validateUrl = self::VALIDATE_URL,
    ) {
    }

    public static function fromEnv(array $env, HttpClient $http): static
    {
        foreach (['YANDEX_SITEKEY', 'YANDEX_SERVER_KEY'] as $name) {
            if (($env[$name] ?? '') === '') {
                throw new \RuntimeException("$name is required for the yandex provider");
            }
        }

        return new static(
            $http,
            $env['YANDEX_SITEKEY'],
            $env['YANDEX_SERVER_KEY'],
            ($env['YANDEX_FAIL_OPEN'] ?? '0') === '1',
            $env['YANDEX_TOKEN_FIELD'] ?? 'smart-token',
            $env['YANDEX_VALIDATE_URL'] ?? self::VALIDATE_URL,
        );
    }

    public function widgetHtml(): string
    {
        return '<script src="https://smartcaptcha.cloud.yandex.ru/captcha.js" defer></script>'
            . '<div id="captcha-container" class="smart-captcha" data-sitekey="'
            . htmlspecialchars($this->siteKey, ENT_QUOTES) . '"></div>';
    }

    public function verify(array $post, string $clientIp, string $host): bool
    {
        $token = $post[$this->tokenField] ?? '';
        if (!is_string($token) || $token === '') {
            return false;
        }

        $response = $this->http->post($this->validateUrl, [
            'secret' => $this->serverKey,
            'token' => $token,
            'ip' => $clientIp,
        ], 5);

        if ($response['status'] !== 200) {
            return $this->failOpen;
        }

        $data = json_decode($response['body'], true);

        if (!is_array($data) || ($data['status'] ?? null) !== 'ok') {
            return false;
        }

        $solvedOn = is_string($data['host'] ?? null) ? $data['host'] : '';
        // Yandex answers ok with an empty host when it could not check, even to bots
        if ($solvedOn === '') {
            return $this->failOpen;
        }

        return self::hostname($solvedOn) === self::hostname($host);
    }

    private static function hostname(string $host): string
    {
        return strtolower((string) preg_replace('/:\d+$/', '', $host));
    }
}
