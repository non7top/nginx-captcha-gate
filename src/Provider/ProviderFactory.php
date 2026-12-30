<?php

declare(strict_types=1);

namespace Gate\Provider;

use Gate\Http\HttpClient;

final class ProviderFactory
{
    private const BUILTIN = [
        'yandex' => YandexSmartCaptcha::class,
        'turnstile' => Turnstile::class,
        'hcaptcha' => HCaptcha::class,
        'recaptcha' => ReCaptcha::class,
        'static' => StaticAnswer::class,
    ];

    /**
     * @param array<string,string> $env
     * @param string $choice from the request, so only built-in names are accepted
     */
    public static function create(array $env, HttpClient $http, string $choice = ''): CaptchaProvider
    {
        if ($choice !== '' && !isset(self::BUILTIN[$choice])) {
            throw new \RuntimeException("unknown captcha '$choice'");
        }
        $name = $choice !== '' ? $choice : ($env['GATE_PROVIDER'] ?? '');
        $class = self::BUILTIN[$name] ?? $name;

        if ($class === '' || !class_exists($class) || !is_subclass_of($class, CaptchaProvider::class)) {
            throw new \RuntimeException(
                "GATE_PROVIDER '$name' is neither a built-in provider (" . implode(', ', array_keys(self::BUILTIN))
                . ') nor an autoloadable class implementing ' . CaptchaProvider::class
            );
        }

        return $class::fromEnv($env, $http);
    }
}
