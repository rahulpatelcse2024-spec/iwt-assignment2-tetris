FROM php:8.2-apache

COPY . /var/www/html/

RUN touch /var/www/html/scores.json \
    && chown -R www-data:www-data /var/www/html \
    && chmod 664 /var/www/html/scores.json

EXPOSE 80
