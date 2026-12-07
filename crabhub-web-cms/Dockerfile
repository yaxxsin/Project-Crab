FROM php:8.2-apache
RUN apt-get update && apt-get install -y --no-install-recommends libpq-dev libicu-dev libzip-dev unzip git \
 && docker-php-ext-install pgsql pdo_pgsql intl zip opcache \
 && a2enmod rewrite \
 && sed -ri 's!/var/www/html!/var/www/html/public!g' /etc/apache2/sites-available/000-default.conf \
 && sed -ri 's!AllowOverride None!AllowOverride All!g' /etc/apache2/apache2.conf \
 && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /var/www/html

# Kode ada di dalam image, bukan bind mount dari Windows: PHP membaca filesystem container (puluhan kali lebih cepat).
# Edit kode masuk lewat compose watch (docker-compose.yml › develop.watch).
COPY composer.json composer.lock ./
RUN composer install --no-interaction --no-scripts --no-autoloader
COPY . .
RUN composer dump-autoload && chown -R www-data:www-data /var/www/html
