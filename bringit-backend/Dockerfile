FROM php:8.3-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends libcurl4-openssl-dev libonig-dev curl \
    && docker-php-ext-install pdo_mysql mbstring curl opcache \
    && a2enmod rewrite headers \
    && rm -rf /var/lib/apt/lists/*

# Konfigurasi PHP produksi: error tidak tampil ke pengguna, versi PHP tidak diumumkan.
RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && printf '%s\n' 'upload_max_filesize=4M' 'post_max_size=5M' 'expose_php=Off' 'date.timezone=Asia/Jakarta' \
        > "$PHP_INI_DIR/conf.d/bringit.ini" \
    && printf '%s\n' 'ServerTokens Prod' 'ServerSignature Off' 'ServerName localhost' \
        > /etc/apache2/conf-available/bringit-security.conf \
    && a2enconf bringit-security

ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN sed -ri 's!/var/www/html!/var/www/html/public!g' /etc/apache2/sites-available/*.conf /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf \
    && printf '%s\n' '<Directory /var/www/html/public>' '    Options -Indexes +FollowSymLinks' '    AllowOverride All' '    Require all granted' '</Directory>' > /etc/apache2/conf-available/bringit.conf \
    && a2enconf bringit

COPY . /var/www/html/
COPY config.example.php /var/www/html/config.php
COPY public/.htaccess /var/www/html/public/.htaccess

RUN chown -R www-data:www-data /var/www/html \
    && mkdir -p /var/www/html/storage \
    && chown www-data:www-data /var/www/html/storage

COPY docker-entrypoint.sh /usr/local/bin/bringit-entrypoint
RUN sed -i 's/\r$//' /usr/local/bin/bringit-entrypoint && chmod +x /usr/local/bin/bringit-entrypoint

EXPOSE 80
ENTRYPOINT ["bringit-entrypoint"]
CMD ["apache2-foreground"]
