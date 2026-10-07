<?php

declare(strict_types=1);

namespace Gate\Tests\Unit;

use Gate\ReturnPath;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ReturnPathTest extends TestCase
{
    /** @return array<string,array{?string,string}> */
    public static function cases(): array
    {
        return [
            'null' => [null, '/'],
            'empty' => ['', '/'],
            'plain path' => ['/bitrix/admin/', '/bitrix/admin/'],
            'path with query' => ['/a/?x=1&y=2', '/a/?x=1&y=2'],
            'encoded chars kept' => ['/a%20b', '/a%20b'],
            'absolute url' => ['https://evil.example/', '/'],
            'protocol relative' => ['//evil.example/', '/'],
            'backslash trick' => ['/\\evil.example', '/'],
            'relative' => ['admin/', '/'],
            'newline' => ["/a\r\nSet-Cookie: x=1", '/'],
            'space' => ['/a b', '/'],
        ];
    }

    #[DataProvider('cases')]
    public function testSanitize(?string $raw, string $expected): void
    {
        $this->assertSame($expected, ReturnPath::sanitize($raw));
    }

    public function testQueryStringKeepsRawRemainderIncludingAmpersands(): void
    {
        $this->assertSame('/a/?x=1&r=2', ReturnPath::fromQueryString('r=/a/?x=1&r=2'));
        $this->assertNull(ReturnPath::fromQueryString('other=1'));
    }
}
