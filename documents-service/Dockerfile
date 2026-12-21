FROM php:8.3.36-cli-bookworm
WORKDIR /app
RUN apt-get update && apt-get install -y --no-install-recommends libpq-dev unzip poppler-utils python3-pil tesseract-ocr tesseract-ocr-spa && docker-php-ext-install pdo_pgsql && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY . .
RUN composer install --no-dev --prefer-dist --no-interaction --no-scripts --optimize-autoloader && chown -R www-data:www-data storage bootstrap/cache
USER www-data
ENV APP_DEBUG=false APP_ENV=production
CMD ["sh","-c","(while true; do php -d memory_limit=512M ocr-worker.php; sleep 5; done) & exec php -d memory_limit=512M -d max_execution_time=160 -d upload_max_filesize=26M -d post_max_size=30M -S 0.0.0.0:4002 public/index.php"]
