<?php

declare(strict_types=1);

namespace Gate\Provider;

use Gate\Http\HttpClient;

interface CaptchaProvider
{
    /** @param array<string,string> $env */
    public static function fromEnv(array $env, HttpClient $http): static;

    /** Markup placed inside the challenge form; may include a script tag. */
    public function widgetHtml(): string;

    /**
     * @param array<string,mixed> $post
     * @param string $host Host header of the request that submitted the form
     */
    public function verify(array $post, string $clientIp, string $host): bool;
}
