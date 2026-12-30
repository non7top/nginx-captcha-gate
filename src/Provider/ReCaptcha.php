<?php

declare(strict_types=1);

namespace Gate\Provider;

final class ReCaptcha extends Siteverify
{
    protected const ENV_PREFIX = 'RECAPTCHA';
    protected const SCRIPT_URL = 'https://www.google.com/recaptcha/api.js';
    protected const VERIFY_URL = 'https://www.google.com/recaptcha/api/siteverify';
    protected const WIDGET_CLASS = 'g-recaptcha';
    protected const TOKEN_FIELD = 'g-recaptcha-response';
}
