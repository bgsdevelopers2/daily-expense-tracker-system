FROM php:8.2-apache

# Enable Apache mod_rewrite and set ServerName
RUN a2enmod rewrite \
    && echo "ServerName localhost" >> /etc/apache2/apache2.conf

# Copy application files from dets/ to Apache document root
COPY dets/ /var/www/html/

# Set permissions for Apache
RUN chown -R www-data:www-data /var/www/html

# Configure Apache to listen on Render's dynamic $PORT (default 10000)
EXPOSE 10000
CMD ["sh", "-c", "PORT=${PORT:-10000}; sed -i \"s/Listen 80/Listen ${PORT}/g\" /etc/apache2/ports.conf; sed -i \"s/:80/:${PORT}/g\" /etc/apache2/sites-available/000-default.conf; apache2-foreground"]
