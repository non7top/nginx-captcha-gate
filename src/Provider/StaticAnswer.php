<?php

declare(strict_types=1);

namespace Gate\Provider;

use Gate\Http\HttpClient;

/** Fixed-answer provider for development and tests; never use in production. */
final class StaticAnswer implements CaptchaProvider
{
    public function __construct(private readonly string $answer)
    {
        if ($answer === '') {
            throw new \InvalidArgumentException('static answer must not be empty');
        }
    }

    public static function fromEnv(array $env, HttpClient $http): static
    {
        return new static($env['STATIC_ANSWER'] ?? '');
    }

    public function widgetHtml(): string
    {
        return '<label>Answer <input type="text" name="captcha_answer" autocomplete="off"></label>';
    }

    public function verify(array $post, string $clientIp, string $host): bool
    {
        $given = $post['captcha_answer'] ?? '';

        return is_string($given) && hash_equals($this->answer, $given);
    }
}
