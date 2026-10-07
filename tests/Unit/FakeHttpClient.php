<?php

declare(strict_types=1);

namespace Gate\Tests\Unit;

use Gate\Http\HttpClient;

final class FakeHttpClient implements HttpClient
{
    /** @var list<array{url:string,fields:array<string,string>,timeout:int}> */
    public array $requests = [];

    public function __construct(private readonly int $status = 200, private readonly string $body = '')
    {
    }

    public function post(string $url, array $fields, int $timeoutSeconds): array
    {
        $this->requests[] = ['url' => $url, 'fields' => $fields, 'timeout' => $timeoutSeconds];

        return ['status' => $this->status, 'body' => $this->body];
    }
}
