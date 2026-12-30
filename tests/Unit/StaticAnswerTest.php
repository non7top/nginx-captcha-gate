<?php

declare(strict_types=1);

namespace Gate\Tests\Unit;

use Gate\Provider\StaticAnswer;
use PHPUnit\Framework\TestCase;

final class StaticAnswerTest extends TestCase
{
    public function testVerify(): void
    {
        $provider = new StaticAnswer('open');

        $this->assertTrue($provider->verify(['captcha_answer' => 'open'], '1.1.1.1', 'example.com'));
        $this->assertFalse($provider->verify(['captcha_answer' => 'closed'], '1.1.1.1', 'example.com'));
        $this->assertFalse($provider->verify([], '1.1.1.1', 'example.com'));
        $this->assertFalse($provider->verify(['captcha_answer' => ['open']], '1.1.1.1', 'example.com'));
    }

    public function testEmptyAnswerIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new StaticAnswer('');
    }
}
