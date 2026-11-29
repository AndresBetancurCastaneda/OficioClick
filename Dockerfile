FROM php:8.2-apache

RUN docker-php-ext-install mysqli \
    && a2enmod rewrite headers

ENV APACHE_DOCUMENT_ROOT=/var/www/html/public

RUN sed -ri "s!/var/www/html!${APACHE_DOCUMENT_ROOT}!g" /etc/apache2/sites-available/*.conf \
    && sed -ri "s!/var/www/!${APACHE_DOCUMENT_ROOT}!g" /etc/apache2/apache2.conf

COPY docker/apache-security.conf /etc/apache2/conf-available/oficioclick-security.conf
RUN a2enconf oficioclick-security

WORKDIR /var/www/html
COPY app/ /var/www/html/app/
COPY database/schema.sql /var/www/html/database/schema.sql
COPY database/migrations/ /var/www/html/database/migrations/
COPY public/ /var/www/html/public/
COPY views/ /var/www/html/views/
COPY tests/*.php /var/www/html/tests/
COPY scripts/create_admin.php /var/www/html/scripts/create_admin.php

EXPOSE 80
