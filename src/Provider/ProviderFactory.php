<?php

declare(strict_types=1);

namespace Gate\Provider;

use Gate\Http\HttpClient;

final class ProviderFactory
{
    private const BUILTIN = [
        'yandex' => YandexSmartCaptcha::class,
        'static' => StaticAnswer::class,
    ];

    /** @param array<string,string> $env */
    public static function create(array $env, HttpClient $http): CaptchaProvider
    {
        $name = $env['GATE_PROVIDER'] ?? '';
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
