FROM php:8.5-fpm-alpine AS runtime
COPY docker/php-fpm.conf /usr/local/etc/php-fpm.d/zz-gate.conf

FROM runtime AS dev
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
RUN mkdir -m 1777 /tmp/composer
ENV COMPOSER_HOME=/tmp/composer
