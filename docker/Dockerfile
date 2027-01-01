FROM node:22.24.0-trixie-slim@sha256:45721e27b64d8e502e2f73c1662ecc4ec1e21da6c750402cbff7b508b4e42298 AS node

FROM serversideup/php:8.5-cli@sha256:4d44e02ca5b122d6f455f495e556329a2e958380fd8055621752a6f4f10bc6b8 AS build

# hadolint ignore=DL3002 # Only the runtime image runs without root.
USER root
WORKDIR /var/www/html

COPY --from=node /usr/local/bin/node /usr/local/bin/node
COPY --from=node /usr/local/lib/node_modules/npm /usr/local/lib/node_modules/npm
RUN ln -s ../lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm

COPY package.json package-lock.json ./
RUN --mount=type=cache,target=/root/.npm npm ci --no-audit --no-fund

ARG SEATPLUS_VERSION=dev-main
ENV COMPOSER_ROOT_VERSION=$SEATPLUS_VERSION

COPY composer.json composer.lock ./
RUN --mount=type=cache,target=/composer/cache \
    composer install --no-dev --prefer-dist --no-scripts --no-autoloader --no-interaction --no-progress \
    && composer check-platform-reqs --no-dev

COPY . .

# The key only lets artisan boot and never reaches a layer.
RUN mkdir -p bootstrap/cache bootstrap/views resources/views storage/framework/views \
    && composer dump-autoload --no-dev --no-scripts --classmap-authoritative \
    && APP_KEY="$(php -r 'echo "base64:", base64_encode(random_bytes(32));')" \
    && export APP_KEY CACHE_DRIVER=array LOG_CHANNEL=stderr VIEW_COMPILED_PATH=/var/www/html/bootstrap/views \
    && php artisan package:discover \
    && php artisan wayfinder:generate \
    && npm run build \
    && php artisan view:cache \
    && echo "$SEATPLUS_VERSION" > VERSION


FROM build AS release

RUN rm -rf docker node_modules package.json package-lock.json resources storage vite.config.js


# Plugin images start here: it has the toolchain, the sources and the locks.
FROM build AS builder

ARG SEATPLUS_VERSION=dev-main
ARG SEATPLUS_REVISION=unknown

LABEL org.opencontainers.image.title="Seatplus builder" \
      org.opencontainers.image.description="Build environment for Seatplus images with plugins" \
      org.opencontainers.image.version="$SEATPLUS_VERSION" \
      org.opencontainers.image.revision="$SEATPLUS_REVISION" \
      org.opencontainers.image.source="https://github.com/seatplus/core" \
      org.opencontainers.image.url="https://github.com/seatplus/core" \
      org.opencontainers.image.documentation="https://github.com/seatplus/core" \
      org.opencontainers.image.authors="Seatplus" \
      org.opencontainers.image.vendor="Seatplus" \
      org.opencontainers.image.licenses="MIT"


FROM serversideup/php:8.5-fpm-nginx@sha256:40790b59ba64446e7f33ed033aa52c0b80af41f003055ef03a5662ea76fb5536 AS runtime

# Laravel alone decides which proxies to trust, so nginx must not rewrite the client address.
ENV APP_ENV=production \
    APP_DEBUG=false \
    APP_CONFIG_CACHE=/tmp/seatplus/config.php \
    APP_ROUTES_CACHE=/tmp/seatplus/routes.php \
    VIEW_COMPILED_PATH=/tmp/seatplus/views \
    CACHE_DRIVER=redis \
    DB_CONNECTION=pgsql \
    QUEUE_CONNECTION=redis \
    SESSION_DRIVER=redis \
    LOG_CHANNEL=stderr \
    LOG_LEVEL=info \
    ESI_LOG_CHANNEL=esi \
    ESI_LOG_LEVEL=warning \
    PHP_OPCACHE_ENABLE=1 \
    S6_READ_ONLY_ROOT=1 \
    TRUSTED_PROXY=off

USER root
WORKDIR /var/www/html

COPY docker/rootfs/ /

# Nothing compiles or sends mail through exim here, but their findings would block a release.
RUN apt-get purge -y linux-libc-dev exim4-base exim4-config

# Rendered here, because the base image would write these files at start, which a read-only root forbids.
RUN S6_INITIALIZED=true NGINX_LISTEN_IP_PROTOCOL=ipv4 sh /etc/entrypoint.d/10-init-webserver-config.sh \
    && ln -sf /dev/stderr /var/log/nginx/error.log \
    && rm -f /usr/bin/composer \
    && chown root:root /var/www /var/www/html \
    && install -d -o www-data -g www-data storage

COPY --from=release /var/www/html/ ./

USER www-data

STOPSIGNAL SIGTERM

HEALTHCHECK --interval=30s --timeout=10s --start-period=60s --start-interval=3s CMD ["seatplus-healthcheck"]

ENTRYPOINT ["seatplus-entrypoint"]
CMD ["web"]

ARG SEATPLUS_VERSION=dev-main
ARG SEATPLUS_REVISION=unknown

LABEL org.opencontainers.image.title="Seatplus" \
      org.opencontainers.image.description="Management platform for EVE Online corporations and alliances" \
      org.opencontainers.image.version="$SEATPLUS_VERSION" \
      org.opencontainers.image.revision="$SEATPLUS_REVISION" \
      org.opencontainers.image.source="https://github.com/seatplus/core" \
      org.opencontainers.image.url="https://github.com/seatplus/core" \
      org.opencontainers.image.documentation="https://github.com/seatplus/core" \
      org.opencontainers.image.authors="Seatplus" \
      org.opencontainers.image.vendor="Seatplus" \
      org.opencontainers.image.licenses="MIT"
