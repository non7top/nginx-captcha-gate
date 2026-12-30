# nginx-captcha-gate

Gate nginx locations (admin panels etc.) behind a captcha. Stock nginx plus PHP-FPM, no Lua.

- nginx checks a signed cookie with `ngx_http_secure_link_module` (needs `--with-http_secure_link_module`); no PHP on the hot path.
- Unauthenticated requests are redirected to `/captcha/`, a PHP page that renders the provider's widget and verifies the answer.
- On success PHP sets `gate_sig`/`gate_exp`: `base64url(md5("<exp><client ip> <host> <captcha choice> <secret>"))`. A pass works only from that IP and on that host name (`example.com` and `www.example.com` count as two).
- Built in: Yandex SmartCaptcha, Cloudflare Turnstile, hCaptcha and reCAPTCHA v2.

## Install from the apt repository

Ubuntu 24.04 or later, or any release with PHP-FPM 8.2+. Packages are signed keyless with sigstore and verified by [apt-cosign](https://github.com/non7top/apt-cosign), which has to be installed first.

    echo 'deb [trusted=yes] sigstore+https://raw.githubusercontent.com/non7top/nginx-captcha-gate/refs/heads/apt-repo/ ./' | sudo tee /etc/apt/sources.list.d/nginx-captcha-gate.list
    sudo tee /etc/apt/apt.conf.d/98nginx-captcha-gate-sigstore <<'EOF'
    Acquire::sigstore::Sources::nginx-captcha-gate {
        Match "https://raw.githubusercontent.com/non7top/nginx-captcha-gate/";
        Enforce::Repo { Owner "non7top"; Name "nginx-captcha-gate"; Pipeline "release.yml"; };
    };
    EOF
    sudo apt-get update
    sudo apt-get install nginx-captcha-gate

`apt-cosign` is what makes `trusted=yes` safe here: it refuses anything without a valid signature. A `.deb` from the releases page can be checked with `gh attestation verify <file> --repo non7top/nginx-captcha-gate` and installed with `sudo apt-get install ./<file>`.

The package creates the `captcha-gate` user and the shared secret, adds the FPM pool to the newest PHP (pin one with `PHP_VERSION` in `/etc/default/captcha-gate`), and reloads PHP and nginx. Then:

1. Put your provider keys in `/etc/captcha-gate/env.conf` and reload PHP-FPM. Without keys `/captcha/` answers 500 and gated URLs stay closed.
2. Include the snippets in the sites to gate (below).

## Install by hand

1. Copy `src/` and `public/` to `/usr/share/nginx-captcha-gate/` and `nginx/*.conf` to `/etc/nginx/captcha-gate/`. No composer needed.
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

## A different captcha per location

`GATE_PROVIDER` is the default. A location picks another built-in one (`yandex`, `turnstile`, `hcaptcha`, `recaptcha`) before the include:

    location ^~ /office/ {
        set $gate_captcha turnstile;
        include /etc/nginx/captcha-gate/protect.conf;
    }

Put that captcha's keys in the env too. A pass opens only locations with the same choice, so a visitor cannot solve one captcha to get past another. The browser holds one pass per host: moving between areas with different choices asks again. A `set` at server level changes the default of one site.

## Configuration (env)

| Variable | Meaning |
| --- | --- |
| `GATE_PROVIDER` | `yandex`, `turnstile`, `hcaptcha`, `recaptcha`, `static`, or a class name implementing `Gate\Provider\CaptchaProvider` |
| `GATE_SECRET` | shared with nginx |
| `GATE_TTL` | pass lifetime in seconds, default 3600 |
| `GATE_COOKIE_SECURE` | `1` to add `Secure` |
| `YANDEX_SITEKEY`, `YANDEX_SERVER_KEY` | required for `yandex` |
| `YANDEX_FAIL_OPEN` | `1` accepts users when Yandex answers non-200 or with an empty `host` (default `0`, fail closed) |
| `YANDEX_TOKEN_FIELD` | default `smart-token` |
| `TURNSTILE_SITEKEY`, `TURNSTILE_SECRET_KEY` | required for `turnstile` |
| `HCAPTCHA_SITEKEY`, `HCAPTCHA_SECRET_KEY` | required for `hcaptcha` |
| `RECAPTCHA_SITEKEY`, `RECAPTCHA_SECRET_KEY` | required for `recaptcha` (v2 checkbox keys) |
| `STATIC_ANSWER` | answer for the dev-only `static` provider |

One Yandex captcha can serve all sites: enable "Disable domain check" on it. The gate rejects tokens solved on any host other than the one being visited, for every provider; all fail closed. hCaptcha reports the host as `not-provided` under heavy load, and those answers are rejected.

## Adding a provider

Implement `Gate\Provider\CaptchaProvider` (`fromEnv`, `widgetHtml`, `verify`), put it under `src/` and set `GATE_PROVIDER` to its class name. For a built-in one, add it to `ProviderFactory::BUILTIN`.

## Development

Everything runs in containers: `make lint`, `make test`, `make e2e`, `make deb-test`, `make up` (dev stack on http://localhost:8080, answer `let-me-in`).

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
