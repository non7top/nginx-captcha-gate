#!/usr/bin/env bash
# Install dist/*.deb with apt and drive the gate through nginx. Runs as root in a throwaway container.
set -euo pipefail

export DEBIAN_FRONTEND=noninteractive
rm -rf /var/lib/apt/lists/*
apt-get update -qq
apt-get install -y -qq curl >/dev/null

# a hand install that linked the snippets to a checkout
mkdir -p /etc/nginx /tmp/checkout
ln -s /tmp/checkout /etc/nginx/captcha-gate

shopt -s nullglob
debs=(/app/dist/*.deb)
[ "${#debs[@]}" -eq 1 ] || { echo "expected one package in dist/, found ${#debs[@]}"; exit 1; }
apt-get install -y -qq -o Dpkg::Options::=--force-confold "${debs[0]}" >/dev/null

fail() { echo "FAIL: $*"; exit 1; }
pass() { echo "PASS: $*"; }

[ -z "$(ls -A /tmp/checkout)" ] && [ ! -L /etc/nginx/captcha-gate ] || fail "wrote through the old symlink"
[ "$(stat -c %a /etc/captcha-gate/secret.map)" = 600 ] || fail "secret mode"
[ "$(stat -c %a /etc/captcha-gate/env.conf)" = 600 ] || fail "env.conf mode"
pass "installed, secret and settings are private"

php=$(basename /etc/php/*)
sed -i 's/"yandex"/"static"/' /etc/captcha-gate/env.conf
echo 'env[STATIC_ANSWER] = "let-me-in"' >>/etc/captcha-gate/env.conf

openssl req -x509 -newkey rsa:2048 -nodes -days 1 -subj /CN=localhost \
    -keyout /tmp/key.pem -out /tmp/cert.pem 2>/dev/null
cat >/etc/nginx/conf.d/test-site.conf <<'EOF'
upstream apache2 {
    server 127.0.0.1:8081;
}
server {
    listen 127.0.0.1:8081;
    return 200 "backend";
}
server {
    listen 127.0.0.1:8443 ssl;
    ssl_certificate /tmp/cert.pem;
    ssl_certificate_key /tmp/key.pem;
    include /etc/nginx/captcha-gate/captcha_locations.conf;
    location ^~ /admin/ {
        include /etc/nginx/captcha-gate/protect.conf;
    }
}
EOF
mkdir -p /run/php
"php-fpm$php" -D
nginx -t -q
nginx

req() { curl -sk -b /tmp/jar -c /tmp/jar -o /tmp/body -w '%{http_code}' "$@"; }
base=https://127.0.0.1:8443

[ "$(req $base/admin/)" = 302 ] || fail "protected path is not redirected"
[ "$(req "$base/captcha/?r=/admin/")" = 200 ] || fail "captcha page"
grep -q captcha_answer /tmp/body || fail "captcha form"
[ "$(req -d r=/admin/ -d captcha_answer=wrong $base/captcha/)" = 403 ] || fail "wrong answer accepted"
[ "$(req -d r=/admin/ -d captcha_answer=let-me-in $base/captcha/)" = 302 ] || fail "right answer"
[ "$(req $base/admin/)" = 200 ] || fail "pass cookie refused"
grep -qx backend /tmp/body || fail "backend not reached"
pass "gate flow on PHP $php"

before=$(cat /etc/captcha-gate/secret.map)
apt-get install -y -qq --reinstall -o Dpkg::Options::=--force-confold "${debs[0]}" >/dev/null
[ "$before" = "$(cat /etc/captcha-gate/secret.map)" ] || fail "secret changed on reinstall"
grep -q '"static"' /etc/captcha-gate/env.conf || fail "settings lost on reinstall"
pass "reinstall keeps the secret and settings"

apt-get remove -y -qq nginx-captcha-gate >/dev/null
[ ! -e "/etc/php/$php/fpm/pool.d/captcha-gate.conf" ] && [ ! -L "/etc/php/$php/fpm/pool.d/captcha-gate.conf" ] ||
    fail "pool left after remove"
"php-fpm$php" -t 2>/dev/null || fail "php-fpm config broken after remove"
nginx -t -q || fail "nginx config broken after remove"
pass "remove leaves nginx and php-fpm valid"

rm /etc/nginx/conf.d/test-site.conf
apt-get purge -y -qq nginx-captcha-gate >/dev/null
[ ! -e /etc/captcha-gate ] && [ ! -e /etc/nginx/conf.d/captcha-gate.conf ] || fail "left after purge"
nginx -t -q || fail "nginx config broken after purge"
pass "purge removes the configuration"
