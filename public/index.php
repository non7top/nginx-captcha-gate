<?php

declare(strict_types=1);

use Gate\Challenge;
use Gate\GateCookie;
use Gate\Http\StreamHttpClient;
use Gate\Provider\ProviderFactory;

spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'Gate\\')) {
        $file = __DIR__ . '/../src/' . str_replace('\\', '/', substr($class, 5)) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

$env = getenv();

try {
    $choice = Challenge::choice($_SERVER, $_POST);
    $challenge = new Challenge(
        ProviderFactory::create($env, new StreamHttpClient(), $choice),
        new GateCookie(
            $env['GATE_SECRET'] ?? '',
            (int) ($env['GATE_TTL'] ?? 3600),
            (string) ($_SERVER['GATE_HOST'] ?? ''),
            $choice,
        ),
        ($env['GATE_COOKIE_SECURE'] ?? '0') === '1',
        $choice,
    );
} catch (Throwable $e) {
    error_log('captcha gate misconfigured: ' . $e->getMessage());
    http_response_code(500);
    exit('Captcha gate is misconfigured.');
}

$result = $challenge->handle($_SERVER, $_POST, time());

http_response_code($result['status']);
foreach ($result['headers'] as $header) {
    header($header, false);
}
echo $result['body'];
