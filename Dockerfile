FROM alpine:3.21

LABEL org.opencontainers.image.title="YOURLS Modern (Alpine + Apache + PHP 8.3)" \
      org.opencontainers.image.description="Lightweight YOURLS URL shortener with modern admin UI, root domain redirect, and SQLite/MySQL support"

# Install Apache2 + PHP 8.3 mod_php + extensions required by YOURLS (SQLite & MySQL)
RUN apk add --no-cache \
        apache2 \
        php83 \
        php83-apache2 \
        php83-bcmath \
        php83-ctype \
        php83-curl \
        php83-dom \
        php83-fileinfo \
        php83-iconv \
        php83-mbstring \
        php83-openssl \
        php83-pdo \
        php83-pdo_mysql \
        php83-pdo_sqlite \
        php83-session \
        php83-simplexml \
        php83-xml \
        php83-xmlwriter \
        php83-zlib \
    && mkdir -p /run/apache2 /var/www/html /usr/src/yourls-user \
    && sed -i 's|^DocumentRoot .*|DocumentRoot "/var/www/html"|' /etc/apache2/httpd.conf \
    && sed -i 's|^[[:space:]]*ErrorLog .*|# ErrorLog overridden in conf.d/yourls.conf|' /etc/apache2/httpd.conf \
    && sed -i 's|^[[:space:]]*CustomLog .*|# CustomLog overridden in conf.d/yourls.conf|' /etc/apache2/httpd.conf \
    && { \
        echo "expose_php = Off"; \
        echo "display_errors = Off"; \
        echo "log_errors = On"; \
        echo "error_log = /dev/stderr"; \
        echo "memory_limit = 128M"; \
        echo "date.timezone = UTC"; \
    } > /etc/php83/conf.d/99-yourls.ini

COPY docker/apache-yourls.conf /etc/apache2/conf.d/yourls.conf
COPY docker/docker-entrypoint.sh /usr/local/bin/docker-entrypoint.sh
RUN sed -i 's/\r$//' /usr/local/bin/docker-entrypoint.sh \
    && chmod +x /usr/local/bin/docker-entrypoint.sh

# Copy YOURLS application files
WORKDIR /var/www/html
COPY . /var/www/html/
RUN rm -rf /var/www/html/docker /var/www/html/Dockerfile /var/www/html/.dockerignore \
    && cp -a /var/www/html/user/. /usr/src/yourls-user/ \
    && chown -R apache:apache /var/www/html

VOLUME ["/var/www/html/user"]

EXPOSE 80

ENTRYPOINT ["/usr/local/bin/docker-entrypoint.sh"]
CMD ["httpd", "-D", "FOREGROUND"]
