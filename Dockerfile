FROM php:8.3-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends ca-certificates libcurl4-openssl-dev libfreetype6-dev libjpeg62-turbo-dev libonig-dev libpng-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" curl gd mbstring pdo_mysql \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && rm -rf /var/lib/apt/lists/*

ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
ENV PORT=80

RUN sed -ri "s!/var/www/html!${APACHE_DOCUMENT_ROOT}!g" /etc/apache2/sites-available/*.conf \
    && sed -ri 's/AllowOverride None/AllowOverride All/' /etc/apache2/apache2.conf \
    && a2enmod headers rewrite \
    && printf 'upload_max_filesize=4M\npost_max_size=5M\n' > /usr/local/etc/php/conf.d/uploads.ini

WORKDIR /var/www/html
COPY --chown=www-data:www-data . /var/www/html
COPY docker/vercel-entrypoint.sh /usr/local/bin/vercel-entrypoint
RUN chmod 755 /usr/local/bin/vercel-entrypoint

EXPOSE 80
ENTRYPOINT ["/usr/local/bin/vercel-entrypoint"]
