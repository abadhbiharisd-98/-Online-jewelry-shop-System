#!/bin/bash
set -e

# Render assigns $PORT dynamically (defaults to 10000)
PORT="${PORT:-10000}"

echo "=================================================="
echo " Online Jewelry Shop - Starting Apache on :${PORT}"
echo " Render Reverse Proxy Fix & Aiven SSL Enabled"
echo "=================================================="

# Update Apache listening port dynamically
sed -i "s/Listen 80/Listen ${PORT}/g" /etc/apache2/ports.conf
sed -i "s/Listen 10000/Listen ${PORT}/g" /etc/apache2/ports.conf 2>/dev/null || true

# Configure VirtualHost with Render Reverse Proxy protections
cat <<EOF > /etc/apache2/sites-available/000-default.conf
<VirtualHost *:${PORT}>
    ServerName localhost
    DocumentRoot /var/www/html

    UseCanonicalName Off
    UseCanonicalPhysicalPort Off

    <Directory /var/www/html>
        Options -Indexes +FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>

    # Trust HTTPS forwarded by Render reverse proxy
    SetEnvIf X-Forwarded-Proto "^https$" HTTPS=on

    ErrorLog \${APACHE_LOG_DIR}/error.log
    CustomLog \${APACHE_LOG_DIR}/access.log combined
</VirtualHost>
EOF

# Ensure AllowOverride All in apache2.conf
sed -i '/<Directory \/var\/www\/>/,/<\/Directory>/ s/AllowOverride None/AllowOverride All/' /etc/apache2/apache2.conf

# Check Apache configuration syntax
apache2ctl -t || true

# Start Apache in foreground
exec apache2-foreground
