<?php

declare(strict_types=1);

namespace Gate\Tests\Unit;

use Gate\Http\HttpClient;
use Gate\Provider\CaptchaProvider;
use Gate\Provider\ProviderFactory;
use Gate\Provider\StaticAnswer;
use Gate\Provider\Turnstile;
use Gate\Provider\YandexSmartCaptcha;
use PHPUnit\Framework\TestCase;

final class AlwaysPass implements CaptchaProvider
{
    public static function fromEnv(array $env, HttpClient $http): static
    {
        return new static();
    }

    public function widgetHtml(): string
    {
        return '';
    }

    public function verify(array $post, string $clientIp, string $host): bool
    {
        return true;
    }
}

final class ProviderFactoryTest extends TestCase
{
    public function testBuiltinProviders(): void
    {
        $http = new FakeHttpClient();

        $this->assertInstanceOf(StaticAnswer::class, ProviderFactory::create(
            ['GATE_PROVIDER' => 'static', 'STATIC_ANSWER' => 'x'],
            $http,
        ));
        $this->assertInstanceOf(YandexSmartCaptcha::class, ProviderFactory::create(
            ['GATE_PROVIDER' => 'yandex', 'YANDEX_SITEKEY' => 'a', 'YANDEX_SERVER_KEY' => 'b'],
            $http,
        ));
    }

    public function testRequestChoiceOverridesDefaultButOnlyWithBuiltins(): void
    {
        $env = ['GATE_PROVIDER' => 'static', 'TURNSTILE_SITEKEY' => 'a', 'TURNSTILE_SECRET_KEY' => 'b'];

        $this->assertInstanceOf(Turnstile::class, ProviderFactory::create($env, new FakeHttpClient(), 'turnstile'));

        $this->expectException(\RuntimeException::class);
        ProviderFactory::create($env, new FakeHttpClient(), AlwaysPass::class);
    }

    public function testCustomProviderByClassName(): void
    {
        $provider = ProviderFactory::create(['GATE_PROVIDER' => AlwaysPass::class], new FakeHttpClient());

        $this->assertInstanceOf(AlwaysPass::class, $provider);
    }

    public function testClassNotImplementingInterfaceIsRejected(): void
    {
        $this->expectException(\RuntimeException::class);

        ProviderFactory::create(['GATE_PROVIDER' => \stdClass::class], new FakeHttpClient());
    }

    public function testUnknownAndMissingProviderAreRejected(): void
    {
        foreach ([['GATE_PROVIDER' => 'nope'], []] as $env) {
            try {
                ProviderFactory::create($env, new FakeHttpClient());
                $this->fail('expected RuntimeException');
            } catch (\RuntimeException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
