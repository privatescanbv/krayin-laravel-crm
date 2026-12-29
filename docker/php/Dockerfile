FROM docker.io/node:22-bookworm AS vite
ARG APP_ENV=production
WORKDIR /build
COPY ./ ./

# clean up
RUN rm -rf tests
RUN rm -rf .git
RUN rm -rf flows


# Install dependencies and build assets
# Pass APP_ENV to build.sh to determine if npm run build should be executed
# required build time for vite, later we mount these in docker compose (dev only)
RUN mv /build/certs /certs
RUN ./build.sh ${APP_ENV}

FROM ghcr.io/privatescanbv/dockerbase/php:8.5-fpm-bookworm
ARG APP_ENV=production
ARG WWWGROUP=1000
ARG WWWUSER=1000
# Baked in at build time so every error report carries the commit it came from.
# Bugsink infers releases from the events themselves; nothing to create server-side.
ARG SENTRY_RELEASE=""
ENV APP_ENV=${APP_ENV}
ENV SENTRY_RELEASE=${SENTRY_RELEASE}

# --- Add Yarn + NodeJS (for frontend builds or tooling) - for Vite server
RUN if [ "$APP_ENV" = "local" ]; then \
      curl -fsSL https://deb.nodesource.com/setup_22.x | bash - && \
      apt-get install -y nodejs && \
      corepack enable && \
      corepack prepare yarn@stable --activate && \
      apt-get clean && \
      rm -rf /var/lib/apt/lists/*; \
      pecl install xdebug && docker-php-ext-enable xdebug; \
    fi

# --- Newer SQLite for the test suite (local only): bookworm ships 3.40.1, the tests need CONCAT_WS (3.44+).
# PHP links libsqlite3 dynamically; /usr/local/lib/<multiarch> comes before the system library in the loader path,
# so pdo_sqlite picks this one up (plain /usr/local/lib comes after it).
ARG SQLITE_VERSION=3550000
ARG SQLITE_YEAR=2026
ARG SQLITE_SHA3_256=21ba795069fe2197759d1622c281c299e1953c6640c327bc5604e2b0a8367a27
RUN if [ "$APP_ENV" = "local" ]; then \
      set -eux; \
      cd /tmp; \
      curl -fsSLo sqlite.tar.gz "https://www.sqlite.org/${SQLITE_YEAR}/sqlite-autoconf-${SQLITE_VERSION}.tar.gz"; \
      echo "SHA3-256(sqlite.tar.gz)= ${SQLITE_SHA3_256}" > sqlite.sha3; \
      [ "$(openssl dgst -sha3-256 sqlite.tar.gz)" = "$(cat sqlite.sha3)" ]; \
      tar xzf sqlite.tar.gz; \
      cd "sqlite-autoconf-${SQLITE_VERSION}"; \
      ./configure --prefix=/usr/local --libdir="/usr/local/lib/$(gcc -print-multiarch)"; \
      make -j"$(nproc)"; \
      make install; \
      ldconfig; \
      cd /tmp && rm -rf sqlite*; \
      php -r 'exit(version_compare((new PDO("sqlite::memory:"))->query("select sqlite_version()")->fetchColumn(), "3.44.0", ">=") ? 0 : 1);'; \
    fi

# Kopieer alleen het nodige uit de Node build stage
COPY --from=vite /build/artisan ./
COPY --from=vite /build/*.lock ./
COPY --from=vite /build/*.json ./
COPY --from=vite /build/*.php ./
COPY --from=vite /build/.docker/start.sh /start.sh
COPY --from=vite /build/app ./app
COPY --from=vite /build/bootstrap ./bootstrap
COPY --from=vite /build/config ./config
COPY --from=vite /build/public/ ./public/
COPY --from=vite /build/resources ./resources
COPY --from=vite /build/routes ./routes
COPY --from=vite /build/lang ./lang
COPY --from=vite /build/docs ./docs
COPY --from=vite /build/design /usr/share/nginx/html/design
COPY --from=vite /build/database ./database
COPY --from=vite /build/artisan ./artisan
COPY --from=vite /build/packages ./packages
COPY --from=vite /build/storage/app/scribe ./storage/app/scribe
COPY --from=vite /build/ai-agents ./ai-agents

ENV VIEW_COMPILED_PATH=/usr/share/nginx/html/storage/framework/views


# Install missing PHP extensions required by dependencies
RUN docker-php-ext-install calendar

# Install Composer and PHP dependencies (ensure vendor/autoload.php exists)
ENV COMPOSER_ALLOW_SUPERUSER=1
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
RUN git config --global --add safe.directory /usr/share/nginx/html
RUN composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader


RUN mkdir -p /usr/local/etc/php-fpm.d \
    && rm -f /usr/local/etc/php-fpm.d/www.conf
COPY .docker/php/fpm-cloud.conf /usr/local/etc/php-fpm.d/zz-fpm.conf

COPY  --from=vite /build/.docker/php/php.ini /usr/local/etc/php/conf.d/docker-php-config.ini
COPY  --from=vite /build/.docker/nginx/templates/default.cloud.conf /etc/nginx/sites-enabled/default
COPY  --from=vite /build/.docker/nginx/nginx.conf /etc/nginx/nginx.conf

# Ensure storage directories have correct permissions for log writing
RUN mkdir -p /usr/share/nginx/html/storage/logs \
    && chown -R www-data:www-data /usr/share/nginx/html/storage \
    && mkdir -p /usr/share/nginx/html/storage/framework/cache \
    && mkdir -p /usr/share/nginx/html/storage/framework/sessions \
    && mkdir -p /usr/share/nginx/html/storage/framework/views \
    && mkdir -p /usr/share/nginx/html/bootstrap/cache \
    && chown -R www-data:www-data /usr/share/nginx/html/storage \
    && chown -R www-data:www-data /usr/share/nginx/html/bootstrap/cache \
    && chmod -R 775 /usr/share/nginx/html/storage \
    && chmod -R 775 /usr/share/nginx/html/bootstrap/cache

RUN rm -rf /usr/share/nginx/html/.env

RUN mkdir -p /docker/mysql/
# These files are not used within the container, but copied in the server
COPY --from=vite /build/.docker/mysql/ /docker/mysql/
COPY --from=vite /build/docker-compose-prod.yml /docker/docker-compose.yml
COPY --from=vite /build/docker-compose-acc.yml /docker/docker-compose-acc.yml

COPY --from=vite /build/.docker/supervisord.conf /etc/supervisor/conf.d/supervisord.conf
COPY --from=vite /build/.docker/json-logger.sh /usr/share/nginx/html/.docker/json-logger.sh
RUN chmod +x /usr/share/nginx/html/.docker/json-logger.sh
# temporary for mail server
COPY --from=vite /build/./docker/config /docker/config
#COPY --from=vite /build/./mailserver.env /docker/mailserver.env
#COPY --from=vite /build.docker/update-flows-n8n.sh /usr/local/bin/update-flows-n8n.sh
COPY --from=vite /build/.docker/config/loki/loki-config.yml /docker/loki/loki-config.yml
COPY --from=vite /build/.docker/config/promtail/promtail-config.yml /docker/promtail/promtail-config.yml
COPY --from=vite /build/create-realm.sh ./create-realm.sh
COPY --from=vite /build/reset_base.sh ./reset_base.sh
COPY --from=vite /build/reset_prod.sh ./reset_prod.sh


COPY --from=vite /build/.docker/execute-folder-scripts.sh ./execute-folder-scripts.sh

RUN /usr/local/bin/prepare-laravel-storage.sh
RUN chmod 0755 ./execute-folder-scripts.sh
RUN touch ./storage/installed

RUN chmod +x /start.sh
ENTRYPOINT ["/bin/bash", "/start.sh"]

EXPOSE 8080
EXPOSE 80
