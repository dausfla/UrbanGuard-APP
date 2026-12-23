FROM composer:2 AS vendor
WORKDIR /app
COPY src/composer.json src/composer.lock ./
RUN composer install --no-dev --optimize-autoloader --no-scripts --ignore-platform-reqs --no-interaction

FROM php:8.2-apache
ENV TZ=Asia/Jakarta
RUN apt-get update && apt-get install -y --no-install-recommends libicu-dev libpng-dev libjpeg62-turbo-dev libfreetype6-dev libzip-dev libgmp-dev \
 && docker-php-ext-configure gd --with-jpeg --with-freetype \
 && docker-php-ext-install -j1 intl gd mysqli zip gmp bcmath opcache \
 && a2enmod rewrite remoteip headers \
 && sed -i 's#^\s*Alias /icons/#\# &#' /etc/apache2/mods-available/alias.conf \
 && apt-get purge -y --auto-remove && rm -rf /var/lib/apt/lists/*
COPY php.ini /usr/local/etc/php/conf.d/zz-urbanguard.ini
COPY apache.conf /etc/apache2/sites-available/000-default.conf
WORKDIR /var/www/app
COPY src/ ./
COPY --from=vendor /app/vendor ./vendor
RUN rm -rf tests tools writable/uploads/* && mkdir -p writable/cache writable/logs writable/session writable/uploads && chown -R www-data:www-data writable
