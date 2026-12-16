FROM php:8.2-apache

COPY . /var/www/html/

RUN touch /var/www/html/scores.json /var/www/html/users.json \
    && chown -R www-data:www-data /var/www/html \
    && chmod 664 /var/www/html/scores.json /var/www/html/users.json

EXPOSE 80
