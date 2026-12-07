# Render PHP 8.2 Apache Deployment Dockerfile for Online Jewelry Shop System
FROM php:8.2-apache

# Install required system libraries
RUN apt-get update && apt-get install -y --no-install-recommends \
    libpng-dev \
    libjpeg-dev \
    libfreetype6-dev \
    libzip-dev \
    zip \
    unzip \
    curl \
    ca-certificates \
    && rm -rf /var/lib/apt/lists/*

# Configure and install PHP extensions (mysqli, pdo_mysql, gd, zip)
RUN docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j$(nproc) mysqli pdo_mysql gd zip

# Enable Apache modules: rewrite, headers
RUN a2enmod rewrite headers

# Reverse proxy fixes: prevent Apache from appending internal port (:10000) in redirects
RUN echo "ServerName localhost" >> /etc/apache2/apache2.conf \
    && echo "UseCanonicalName Off" >> /etc/apache2/apache2.conf \
    && echo "UseCanonicalPhysicalPort Off" >> /etc/apache2/apache2.conf

# Enable AllowOverride All so .htaccess works properly
RUN sed -i '/<Directory \/var\/www\/>/,/<\/Directory>/ s/AllowOverride None/AllowOverride All/' /etc/apache2/apache2.conf

# Set application directory
WORKDIR /var/www/html

# Copy application files
COPY . /var/www/html/

# Copy and normalize line endings for start.sh
COPY start.sh /usr/local/bin/start.sh
RUN tr -d '\r' < /usr/local/bin/start.sh > /usr/local/bin/start_clean.sh \
    && mv /usr/local/bin/start_clean.sh /usr/local/bin/start.sh \
    && chmod +x /usr/local/bin/start.sh

# Set permissions for Apache and uploads directory
RUN mkdir -p /var/www/html/assets/uploads/products /var/www/html/assets/uploads/avatar /var/www/html/admin/assets/uploads \
    && chown -R www-data:www-data /var/www/html \
    && chmod -R 755 /var/www/html \
    && chmod -R 775 /var/www/html/assets/uploads /var/www/html/admin/assets/uploads

# Expose Render dynamic port
EXPOSE 10000 80

# Execute Apache startup script
CMD ["/usr/local/bin/start.sh"]
