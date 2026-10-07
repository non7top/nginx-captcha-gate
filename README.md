# ngx-captcha-gate

Gate nginx locations (admin panels etc.) behind a captcha. Stock nginx plus PHP-FPM, no Lua.

- nginx checks a signed cookie with `ngx_http_secure_link_module` (needs `--with-http_secure_link_module`); no PHP on the hot path.
- Unauthenticated requests are redirected to `/captcha/`, a PHP page that renders the provider's widget and verifies the answer.
- On success PHP sets `gate_sig`/`gate_exp`: `base64url(md5("<exp><client ip> <secret>"))`, bound to `$remote_addr`.

## Install

1. Put `nginx/gate_secret.conf.example` (as a real file, mode 0640) in `http {}` and set the same value as `GATE_SECRET` for PHP.
2. In the server block: `include .../captcha_locations.conf;` (adjust `fastcgi_pass` and the `SCRIPT_FILENAME` path to `public/index.php`).
3. In each protected location: `include .../gate.conf;`.
4. `composer install --no-dev`, and pass the env vars below to PHP-FPM (`clear_env = no`).

Behind a CDN or proxy configure `real_ip` so `$remote_addr` is the client. Rate-limit `/captcha/` with `limit_req`.

## Configuration (env)

| Variable | Meaning |
| --- | --- |
| `GATE_PROVIDER` | `yandex`, `static`, or a class name implementing `Gate\Provider\CaptchaProvider` |
| `GATE_SECRET` | shared with nginx |
| `GATE_TTL` | pass lifetime in seconds, default 3600 |
| `GATE_COOKIE_SECURE` | `1` to add `Secure` |
| `YANDEX_SITEKEY`, `YANDEX_SERVER_KEY` | required for `yandex` |
| `YANDEX_FAIL_OPEN` | `1` accepts users when Yandex answers non-200 (default `0`, fail closed) |
| `YANDEX_TOKEN_FIELD` | default `smart-token` |
| `STATIC_ANSWER` | answer for the dev-only `static` provider |

## Adding a provider

Implement `Gate\Provider\CaptchaProvider` (`fromEnv`, `widgetHtml`, `verify`), make it autoloadable and set `GATE_PROVIDER` to its class name. For a built-in one, add it to `ProviderFactory::BUILTIN`.

## Development

Everything runs in containers: `make lint`, `make test`, `make e2e`, `make up` (dev stack on http://localhost:8080, answer `let-me-in`).
