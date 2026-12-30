<?php

declare(strict_types=1);

namespace Gate\Provider;

use Gate\Http\HttpClient;

/** The verify API shared by Turnstile, hCaptcha and reCAPTCHA v2. */
abstract class Siteverify implements CaptchaProvider
{
    protected const ENV_PREFIX = '';
    protected const SCRIPT_URL = '';
    protected const VERIFY_URL = '';
    protected const WIDGET_CLASS = '';
    protected const TOKEN_FIELD = '';

    final public function __construct(
        private readonly HttpClient $http,
        private readonly string $siteKey,
        private readonly string $secretKey,
    ) {
    }

    public static function fromEnv(array $env, HttpClient $http): static
    {
        $keys = [];
        foreach ([static::ENV_PREFIX . '_SITEKEY', static::ENV_PREFIX . '_SECRET_KEY'] as $name) {
            if (($env[$name] ?? '') === '') {
                throw new \RuntimeException("$name is required for this provider");
            }
            $keys[] = $env[$name];
        }

        return new static($http, ...$keys);
    }

    public function widgetHtml(): string
    {
        return '<script src="' . static::SCRIPT_URL . '" async defer></script>'
            . '<div class="' . static::WIDGET_CLASS . '" data-sitekey="'
            . htmlspecialchars($this->siteKey, ENT_QUOTES) . '"></div>';
    }

    public function verify(array $post, string $clientIp, string $host): bool
    {
        $token = $post[static::TOKEN_FIELD] ?? '';
        if (!is_string($token) || $token === '') {
            return false;
        }

        $response = $this->http->post(static::VERIFY_URL, [
            'secret' => $this->secretKey,
            'response' => $token,
            'remoteip' => $clientIp,
        ], 5);

        $data = $response['status'] === 200 ? json_decode($response['body'], true) : null;
        if (!is_array($data) || ($data['success'] ?? null) !== true || !is_string($data['hostname'] ?? null)) {
            return false;
        }

        return strcasecmp($data['hostname'], (string) preg_replace('/:\d+$/', '', $host)) === 0;
    }
}
