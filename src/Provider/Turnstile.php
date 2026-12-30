<?php

declare(strict_types=1);

namespace Gate\Provider;

final class Turnstile extends Siteverify
{
    protected const ENV_PREFIX = 'TURNSTILE';
    protected const SCRIPT_URL = 'https://challenges.cloudflare.com/turnstile/v0/api.js';
    protected const VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';
    protected const WIDGET_CLASS = 'cf-turnstile';
    protected const TOKEN_FIELD = 'cf-turnstile-response';
}
