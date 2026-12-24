# syntax=docker/dockerfile:1
#
# Jeden obraz, dwa cele: base → vendor → assets → dev / prod.
# Cel `dev` obsługuje lokalny Compose, cel `prod` — Cloud Run (ADR-002).

# ---------------------------------------------------------------------------
# base — wspólny fundament PHP dla etapów budujących i dla celu `dev`
# ---------------------------------------------------------------------------
# Wersja przypięta co do łatki: przy kolejnej łatce PHP podbij RAZEM ten `FROM`, `FROM … AS prod` niżej,
# obie bramki minimalnej wersji i `config.platform.php` w composer.json.
FROM php:8.4.29-cli-bookworm AS base

# Ta sama bramka minimalnej wersji PHP co w celu `prod` — pilnuje, żeby odpięcie tagu na pływający nie cofnęło
# po cichu wersji (stary obraz bazowy w cache'u).
RUN php -r 'exit(version_compare(PHP_VERSION, "8.4.29", ">=") ? 0 : 1);' \
    || { echo "PHP $(php -r 'echo PHP_VERSION;') < 8.4.29 — obraz bazowy bez łatki bezpieczeństwa" >&2; exit 1; }

COPY --from=mlocati/php-extension-installer:latest /usr/bin/install-php-extensions /usr/local/bin/

# soap jest wymagany przez gusapi/gusapi (CSOService), reszta to zestaw
# używany przez Laravela, Filamenta i obsługę obrazów. ffi + libvips to silnik
# skalowania zdjęć (jcupitt/vips przez spatie/image, ADR-023) — `libvips-tools`
# zamiast nazwy samej biblioteki, bo ta zmienia się między wydaniami Debiana
# (libvips42 / libvips42t64), a pakiet narzędzi ciągnie właściwą.
RUN install-php-extensions \
        pdo_mysql \
        mbstring \
        exif \
        pcntl \
        bcmath \
        gd \
        zip \
        intl \
        soap \
        ffi \
    && apt-get update \
    && apt-get install -y --no-install-recommends libvips-tools \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/* /tmp/*

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

WORKDIR /var/www/html

# ---------------------------------------------------------------------------
# vendor — zależności PHP bez pakietów deweloperskich, dla celu `prod`
# ---------------------------------------------------------------------------
FROM base AS vendor

COPY composer.json composer.lock ./

# --no-scripts, bo skrypty post-autoload-dump wołają artisana, a kodu aplikacji
# jeszcze tu nie ma. Autoloader domyka prod-entrypoint.
RUN composer install \
        --no-dev \
        --no-interaction \
        --no-scripts \
        --no-progress \
        --prefer-dist \
        --optimize-autoloader

# ---------------------------------------------------------------------------
# assets — build front-endu, wynik trafia do celu `prod` jako public/build
# ---------------------------------------------------------------------------
FROM node:22-bookworm-slim AS assets

WORKDIR /var/www/html

COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund

# vendor jest potrzebny dwóm wejściom: motyw Filamenta importuje arkusz z
# vendor/filament/filament, a arkusz Breeze skanuje widoki paginacji Laravela
# (vendor/laravel/framework/**/Pagination/**) — bez niego klasy wypadłyby z gotowego arkusza.
COPY --from=vendor /var/www/html/vendor ./vendor
COPY vite.config.js ./
COPY resources ./resources

RUN npm run build

# ---------------------------------------------------------------------------
# dev — lokalne środowisko; kod wchodzi powiązaniem katalogu, nie COPY
# ---------------------------------------------------------------------------
FROM base AS dev

# pcov jest sterownikiem pokrycia dla testów mutacyjnych z /review-implementation.
RUN install-php-extensions pcov \
    && rm -rf /tmp/*

# Node zostaje w obrazie `dev`, żeby dało się wołać npm z kontenera aplikacji;
# klient MySQL-a — żeby dało się zajrzeć do bazy bez wychodzenia na hosta.
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        ca-certificates \
        curl \
        git \
        gnupg \
        default-mysql-client \
        unzip \
    && curl -fsSL https://deb.nodesource.com/setup_22.x | bash - \
    && apt-get install -y --no-install-recommends nodejs \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

COPY docker/php/dev.ini /usr/local/etc/php/conf.d/zz-lowiska.ini
COPY docker/dev-entrypoint.sh /usr/local/bin/dev-entrypoint
RUN chmod +x /usr/local/bin/dev-entrypoint

ENTRYPOINT ["dev-entrypoint"]
CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]

# ---------------------------------------------------------------------------
# prod — FrankenPHP w trybie classic, pod Cloud Run (ADR-002)
# ---------------------------------------------------------------------------
FROM dunglas/frankenphp:1.14.2-php8.4.29-trixie AS prod

# Minimalna wersja PHP z łatkami bezpieczeństwa (8.4.29, 2026-12-17: m.in. CVE-2026-150185, CVE-2026-150739;
# wcześniej 8.4.28 z 2026-11-19). Źródłem prawdy jest pin w `FROM`; bramka pilnuje, żeby odpięcie tagu na pływający
# nie cofnęło po cichu wersji. Podnoś ją razem z oboma `FROM`.
RUN php -r 'exit(version_compare(PHP_VERSION, "8.4.29", ">=") ? 0 : 1);' \
    || { echo "PHP $(php -r 'echo PHP_VERSION;') < 8.4.29 — obraz bazowy bez łatki bezpieczeństwa" >&2; exit 1; }

COPY --from=mlocati/php-extension-installer:latest /usr/bin/install-php-extensions /usr/local/bin/
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

RUN install-php-extensions \
        pdo_mysql \
        mbstring \
        exif \
        pcntl \
        bcmath \
        gd \
        zip \
        intl \
        soap \
        ffi \
        opcache \
    && rm -rf /tmp/*

# tini jako PID 1 — Cloud Run wysyła SIGTERM przy skalowaniu w dół, a bez
# poprawnej propagacji sygnału żądania w locie zostałyby urwane.
# libvips — silnik skalowania zdjęć (ADR-023), jak w etapie `base`.
RUN apt-get update \
    && apt-get install -y --no-install-recommends tini libvips-tools \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /app

COPY docker/php/prod.ini /usr/local/etc/php/conf.d/zz-lowiska.ini
COPY docker/Caddyfile /etc/caddy/Caddyfile
COPY docker/caddy/ /etc/caddy/snippets/

COPY . .
COPY --from=vendor /var/www/html/vendor ./vendor
COPY --from=assets /var/www/html/public/build ./public/build

COPY docker/prod-entrypoint.sh /usr/local/bin/prod-entrypoint
RUN chmod +x /usr/local/bin/prod-entrypoint \
    && composer dump-autoload --no-dev --optimize --no-interaction --no-scripts \
    && chown -R www-data:www-data storage bootstrap/cache

ENV SERVER_NAME=":8080"
ENV PORT=8080

EXPOSE 8080

ENTRYPOINT ["/usr/bin/tini", "--", "prod-entrypoint"]
CMD ["frankenphp", "run", "--config", "/etc/caddy/Caddyfile"]
