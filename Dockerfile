# Cooltek container (PHP 8.5 + Apache) for hosts such as Render. See README, "Online demo".
#
#   app     PHP extensions + Composer packages (no dev packages)
#   assets  builds the CSS/JS with Vite (needs the app's Blade/PHP files for Tailwind)
#   final   app + built assets, hardened Apache, started by docker-entrypoint.sh

FROM php:8.5-apache AS app

RUN apt-get update \
    && apt-get install -y --no-install-recommends libicu-dev libjpeg62-turbo-dev libpng-dev libwebp-dev libzip-dev unzip \
    && docker-php-ext-configure gd --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" bcmath exif gd intl pdo_mysql zip \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress

COPY . .
RUN composer dump-autoload --optimize --no-dev --no-interaction


FROM node:22-alpine AS assets

WORKDIR /app
COPY package.json package-lock.json .npmrc ./
RUN npm ci --no-audit --no-fund
COPY . .
COPY --from=app /var/www/html/vendor/laravel/framework/src/Illuminate/Pagination/resources/views ./vendor/laravel/framework/src/Illuminate/Pagination/resources/views
RUN npm run build


FROM app AS final

COPY --from=assets /app/public/build ./public/build

# PHP: production defaults, larger uploads for photos/videos, no version header.
RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && printf '%s\n' \
        'expose_php = Off' \
        'memory_limit = 256M' \
        'upload_max_filesize = 50M' \
        'post_max_size = 55M' \
        'max_execution_time = 60' \
        'opcache.validate_timestamps = 0' \
        > "$PHP_INI_DIR/conf.d/zz-cooltek.ini"

# Apache: serve only public/, allow the .htaccess rules (routing, media lock-down),
# hide version details, listen on the port the host gives ($PORT), and cap workers
# so a small (512 MB) instance cannot run out of memory. A folder's address is not given a
# slash at the end (DirectorySlash): behind the HTTPS proxy that answer would point visitors
# to http:// on this inner port; the app answers instead (its own "not found" page).
# Built CSS/JS/fonts have a content hash in their names (a change means a new name), so
# phones may keep them for a year without asking again; the sample pictures for a week.
# A missing file is answered by Laravel (index.php), so a 404 is never cached this way.
ENV PORT=10000
RUN sed -ri 's!DocumentRoot /var/www/html!DocumentRoot /var/www/html/public!' /etc/apache2/sites-available/000-default.conf \
    && sed -ri 's!<VirtualHost \*:80>!<VirtualHost *:${PORT}>!' /etc/apache2/sites-available/000-default.conf \
    && sed -ri 's!^Listen 80$!Listen ${PORT}!' /etc/apache2/ports.conf \
    && sed -ri 's!^(\s*MaxRequestWorkers\s+).*!\110!' /etc/apache2/mods-available/mpm_prefork.conf \
    && printf '%s\n' \
        'ServerName localhost' \
        'ServerTokens Prod' \
        'ServerSignature Off' \
        'TraceEnable Off' \
        '<Directory /var/www/html/public>' \
        '    AllowOverride All' \
        '    Require all granted' \
        '    Options -Indexes' \
        '    <IfModule dir_module>' \
        '        DirectorySlash Off' \
        '    </IfModule>' \
        '</Directory>' \
        '<IfModule headers_module>' \
        '    <Directory /var/www/html/public/build/assets>' \
        '        Header set Cache-Control "public, max-age=31536000, immutable"' \
        '    </Directory>' \
        '    <Directory /var/www/html/public/images>' \
        '        Header set Cache-Control "public, max-age=604800"' \
        '    </Directory>' \
        '</IfModule>' \
        > /etc/apache2/conf-available/zz-cooltek.conf \
    && a2enconf zz-cooltek \
    && a2enmod rewrite headers \
    # Apache's stock /icons/ folder (its directory-listing pictures) would answer at /icons/ on
    # this site and tell scanners what server runs it: turned off.
    && sed -ri 's!^(\s*)(Alias /icons/)!\1#\2!' /etc/apache2/mods-available/alias.conf

RUN mkdir -p storage/logs storage/framework/cache/data storage/framework/sessions storage/framework/views bootstrap/cache public/media \
    && sed -i 's/\r$//' docker-entrypoint.sh \
    && chmod +x docker-entrypoint.sh \
    && chown -R www-data:www-data storage bootstrap/cache database public/media

EXPOSE 10000
CMD ["./docker-entrypoint.sh"]
