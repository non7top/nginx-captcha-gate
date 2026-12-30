# nginx-captcha-gate

Gate nginx locations (admin panels etc.) behind a captcha. Stock nginx plus PHP-FPM, no Lua.

- nginx checks a signed cookie with `ngx_http_secure_link_module` (needs `--with-http_secure_link_module`); no PHP on the hot path.
- Unauthenticated requests are redirected to `/captcha/`, a PHP page that renders the provider's widget and verifies the answer.
- On success PHP sets `gate_sig`/`gate_exp`: `base64url(md5("<exp><client ip> <secret>"))`, bound to `$remote_addr`.

## Install

1. Copy `src/` and `public/` to `/opt/nginx-captcha-gate/` and `nginx/*.conf` to `/etc/nginx/captcha-gate/`. No composer needed.
2. Install `nginx/http.conf.example` as `/etc/nginx/conf.d/captcha-gate.conf` (mode 0640) with a real secret.
3. Run a PHP 8.2+ FPM pool on `/run/php/captcha-gate.sock` with the env vars below, set via `env[...]`.

`gate.conf` uses `if`/`return`, which nested locations do not inherit: include it in every nested location too. A regex location at server level (such as `\.php$`) outranks a plain prefix location, so protect paths with `location ^~`.

Behind a CDN or proxy configure `real_ip` so `$remote_addr` is the client.

## Bitrix admin on ISPConfig

Put this in the site's "nginx Directives":

    include /etc/nginx/captcha-gate/captcha_locations.conf;
    location ^~ /bitrix/admin/ {
        include /etc/nginx/captcha-gate/protect.conf;
    }

Keep `^~`: without it, regex locations answer some URLs under the path without the gate.

If the site syncs with 1C, also add:

    include /etc/nginx/captcha-gate/bitrix_1c_exchange.conf;

This gates `/bitrix/admin/` only. Logins through public pages (`?login=yes`, auth components) are not covered. Set `GATE_TTL` to a working day: an expired pass redirects admin AJAX requests too. The location also bypasses ISPConfig's suspended-site page for `/bitrix/admin/`, so remove the block when suspending a site.

## Configuration (env)

| Variable | Meaning |
| --- | --- |
| `GATE_PROVIDER` | `yandex`, `static`, or a class name implementing `Gate\Provider\CaptchaProvider` |
| `GATE_SECRET` | shared with nginx |
| `GATE_TTL` | pass lifetime in seconds, default 3600 |
| `GATE_COOKIE_SECURE` | `1` to add `Secure` |
| `YANDEX_SITEKEY`, `YANDEX_SERVER_KEY` | required for `yandex` |
| `YANDEX_FAIL_OPEN` | `1` accepts users when Yandex answers non-200 or with an empty `host` (default `0`, fail closed) |
| `YANDEX_TOKEN_FIELD` | default `smart-token` |
| `STATIC_ANSWER` | answer for the dev-only `static` provider |

One Yandex captcha can serve all sites: enable "Disable domain check" on it. The gate rejects tokens solved on any host other than the one being visited.

## Adding a provider

Implement `Gate\Provider\CaptchaProvider` (`fromEnv`, `widgetHtml`, `verify`), put it under `src/` and set `GATE_PROVIDER` to its class name. For a built-in one, add it to `ProviderFactory::BUILTIN`.

## Development

Everything runs in containers: `make lint`, `make test`, `make e2e`, `make up` (dev stack on http://localhost:8080, answer `let-me-in`).

## License

Apache License 2.0; see [LICENSE](LICENSE) and [NOTICE](NOTICE).

## Attribution & Prior Art

This section is a request. It does not alter the license: the official published text of the license named in [LICENSE](LICENSE) applies verbatim.

The core concept, architecture, and workflow design behind this project were
originally conceived and designed by Vladimir Berezhnoy <non7top@gmail.com>
(https://github.com/non7top).
If you build upon these ideas, create a derivative implementation, or
incorporate them into another tool, please include a credit in your
project's README, release notes, or prior art section:

> Inspired by prior work by Vladimir Berezhnoy (https://github.com/non7top)

### Reciprocal Credit

I strive to give proper credit to the tools, patterns, and prior art that
inspire my own work. If you notice any missing or incomplete attribution in this
project, please open an issue or reach out directly at non7top@gmail.com so I
can promptly correct it.
