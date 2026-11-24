
FROM php:8.3-apache

RUN docker-php-ext-install pdo_mysql \
    && a2enmod rewrite headers

RUN sed -i 's/Listen 80/Listen 10000/' /etc/apache2/ports.conf \
    && sed -i 's/<VirtualHost \*:80>/<VirtualHost *:10000>/' /etc/apache2/sites-available/000-default.conf

WORKDIR /var/www/html

COPY . /var/www/html/

RUN mkdir -p /var/www/html/logs /var/www/html/uploads/payment-proofs \
    && chown -R www-data:www-data /var/www/html/logs /var/www/html/uploads \
    && chmod -R 775 /var/www/html/logs /var/www/html/uploads

EXPOSE 10000

CMD ["apache2-foreground"]