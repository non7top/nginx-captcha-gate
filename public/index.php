<?php

declare(strict_types=1);

use Gate\Challenge;
use Gate\GateCookie;
use Gate\Http\StreamHttpClient;
use Gate\Provider\ProviderFactory;

require __DIR__ . '/../vendor/autoload.php';

$env = getenv();

try {
    $challenge = new Challenge(
        ProviderFactory::create($env, new StreamHttpClient()),
        new GateCookie($env['GATE_SECRET'] ?? '', (int) ($env['GATE_TTL'] ?? 3600)),
        ($env['GATE_COOKIE_SECURE'] ?? '0') === '1',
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
