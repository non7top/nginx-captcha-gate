<?php

declare(strict_types=1);

namespace Gate\Provider;

final class HCaptcha extends Siteverify
{
    protected const ENV_PREFIX = 'HCAPTCHA';
    protected const SCRIPT_URL = 'https://js.hcaptcha.com/1/api.js';
    protected const VERIFY_URL = 'https://api.hcaptcha.com/siteverify';
    protected const WIDGET_CLASS = 'h-captcha';
    protected const TOKEN_FIELD = 'h-captcha-response';
}
