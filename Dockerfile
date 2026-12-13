FROM dunglas/frankenphp:1-php8.3-alpine

WORKDIR /app

# Install required PHP MySQL extensions and CA certificates for TLS database connections
RUN apk add --no-cache ca-certificates \
    && install-php-extensions mysqli pdo_mysql \
    && update-ca-certificates

# Copy application source (sensitive/test files excluded via .dockerignore)
COPY . /app

# Ensure production PHP defaults (errors logged, never displayed)
RUN { \
        echo "display_errors=Off"; \
        echo "log_errors=On"; \
        echo "expose_php=Off"; \
        echo "session.use_strict_mode=1"; \
        echo "session.use_only_cookies=1"; \
    } > /usr/local/etc/php/conf.d/scorehive-prod.ini

ENV PORT=80 \
    XDG_DATA_HOME=/tmp/caddy-data \
    XDG_CONFIG_HOME=/tmp/caddy-config

EXPOSE 80

CMD ["frankenphp", "run", "--config", "/app/Caddyfile"]
