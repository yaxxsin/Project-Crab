FROM php:8.2-apache AS base
RUN apt-get update && apt-get install -y --no-install-recommends libpq-dev libicu-dev libzip-dev unzip git \
 && docker-php-ext-install pgsql pdo_pgsql intl zip opcache \
 && a2enmod rewrite \
 && sed -ri 's!/var/www/html!/var/www/html/public!g' /etc/apache2/sites-available/000-default.conf \
 && sed -ri 's!AllowOverride None!AllowOverride All!g' /etc/apache2/apache2.conf \
 && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /var/www/html

# Produksi (docker-compose.prod.yml, target prod): tanpa paket dev, kode tidak berubah setelah build.
FROM base AS prod
RUN printf 'opcache.validate_timestamps=0\nopcache.memory_consumption=128\nexpose_php=Off\n' > /usr/local/etc/php/conf.d/zz-prod.ini \
 && sed -ri 's!^ServerTokens .*!ServerTokens Prod!; s!^ServerSignature .*!ServerSignature Off!' /etc/apache2/conf-available/security.conf \
 && a2enmod headers \
 && printf 'Header always set X-Content-Type-Options nosniff\nHeader always set X-Frame-Options SAMEORIGIN\nHeader always set Referrer-Policy strict-origin-when-cross-origin\n' >> /etc/apache2/conf-available/security.conf
COPY composer.json composer.lock ./
RUN composer install --no-interaction --no-scripts --no-autoloader --no-dev
COPY . .
RUN composer dump-autoload --optimize --no-dev && chown -R www-data:www-data /var/www/html/writable

# Dev (target bawaan untuk docker-compose.yml): kode ada di dalam image, bukan bind mount dari Windows: PHP membaca
# filesystem container (puluhan kali lebih cepat). Edit kode masuk lewat compose watch (docker-compose.yml › develop.watch).
FROM base AS dev
COPY composer.json composer.lock ./
RUN composer install --no-interaction --no-scripts --no-autoloader
COPY . .
RUN composer dump-autoload && chown -R www-data:www-data /var/www/html
