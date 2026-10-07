<?php

declare(strict_types=1);

namespace Gate\Http;

interface HttpClient
{
    /**
     * @param array<string,string> $fields
     * @return array{status:int,body:string} status 0 means the request failed
     */
    public function post(string $url, array $fields, int $timeoutSeconds): array;
}
