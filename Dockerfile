# One image for everything PHP: the web server, the console, the migrations and the worker.
FROM dunglas/frankenphp:1-php8.5

# Composer, copied out of its official image.
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Composer refuses to run plugins as root unless it recognises that it is inside Docker.
# Symfony Flex is a plugin, so say it outright and do not depend on that detection.
ENV COMPOSER_ALLOW_SUPERUSER=1

# The image runs the application in production mode unless a container says otherwise.
ENV APP_ENV=prod

# PHP extensions: pdo_mysql lets PHP talk to MySQL, redis lets it talk to Redis, pcntl
# lets the worker hear a request to stop, and zip lets Composer unpack the libraries it
# downloads. install-php-extensions ships with the FrankenPHP image.
RUN install-php-extensions pcntl pdo_mysql redis zip

# Our own PHP settings: how large an uploaded file may be.
COPY docker/php/uploads.ini $PHP_INI_DIR/conf.d/uploads.ini

WORKDIR /app

# Libraries first. Docker reuses this layer until composer.json or a lock file changes,
# so editing application code does not download everything again.
COPY composer.json composer.lock symfony.lock ./
RUN composer install --no-interaction --no-scripts

# Then the application itself, and the scripts Composer skipped above. They need
# bin/console, which only exists now, and they build Symfony's cache for production.
COPY . .
RUN composer run-script post-install-cmd
