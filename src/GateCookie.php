<?php

declare(strict_types=1);

namespace Gate;

/**
 * Signed pass cookie checked by nginx secure_link with
 * secure_link_md5 "$secure_link_expires$remote_addr $gate_secret$gate_captcha".
 */
final class GateCookie
{
    public const SIG_COOKIE = 'gate_sig';
    public const EXP_COOKIE = 'gate_exp';

    /** @param string $scope captcha chosen by the location; a pass opens only that choice */
    public function __construct(
        private readonly string $secret,
        private readonly int $ttl,
        private readonly string $scope = '',
    ) {
        if ($secret === '') {
            throw new \InvalidArgumentException('gate secret must not be empty');
        }
    }

    public function sign(int $expires, string $ip): string
    {
        $digest = md5($expires . $ip . ' ' . $this->secret . $this->scope, true);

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
