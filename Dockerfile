# Khusus development.
FROM node:24-bookworm-slim AS node

FROM php:8.5-cli-bookworm

# Node dibutuhkan di sini karena plugin Vite Wayfinder memanggil `php artisan`.
COPY --from=node /usr/local/bin/node /usr/local/bin/node
COPY --from=node /usr/local/lib/node_modules /usr/local/lib/node_modules
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

# gd dan zip dibutuhkan phpoffice/phpspreadsheet (ekspor Excel rekap nilai, maatwebsite/excel).
RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip libzip-dev libpng-dev \
    && rm -rf /var/lib/apt/lists/* \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql pcntl zip gd \
    && ln -s ../lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -s ../lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx \
    && groupadd -g 1000 app \
    && useradd -u 1000 -g 1000 -m app

# Batas unggah lampiran (20 MB per berkas, lihat config/lampiran.php).
COPY docker/php/uploads.ini /usr/local/etc/php/conf.d/zz-uploads.ini

USER app
WORKDIR /app

EXPOSE 8000
CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]
