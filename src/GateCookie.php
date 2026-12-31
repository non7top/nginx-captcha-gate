<?php

declare(strict_types=1);

namespace Gate;

/**
 * Signed pass cookie checked by nginx secure_link with
 * secure_link_md5 "$secure_link_expires$remote_addr $host $gate_captcha $gate_secret".
 */
final class GateCookie
{
    public const SIG_COOKIE = 'gate_sig';
    public const EXP_COOKIE = 'gate_exp';

    /**
     * A pass opens only the host and the captcha choice it was solved for.
     *
     * @param string $host nginx $host
     */
    public function __construct(
        private readonly string $secret,
        private readonly int $ttl,
        private readonly string $host,
        private readonly string $scope = '',
    ) {
        if ($secret === '') {
            throw new \InvalidArgumentException('gate secret must not be empty');
        }
        if ($host === '') {
            throw new \InvalidArgumentException('GATE_HOST is missing, update captcha_locations.conf');
        }
    }

    public function sign(int $expires, string $ip): string
    {
        $digest = md5("$expires$ip {$this->host} {$this->scope} {$this->secret}", true);

        return rtrim(strtr(base64_encode($digest), '+/', '-_'), '=');
    }

    /** @return array{sig:string,exp:int} */
    public function issue(string $ip, int $now): array
    {
        $exp = $now + $this->ttl;

        return ['sig' => $this->sign($exp, $ip), 'exp' => $exp];
    }

    public function verify(string $sig, int $expires, string $ip, int $now): bool
    {
        return $expires > $now && hash_equals($this->sign($expires, $ip), $sig);
    }

    public function ttl(): int
    {
        return $this->ttl;
    }
}
