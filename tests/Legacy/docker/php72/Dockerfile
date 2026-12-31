# PHP 7.2 + Composer, dùng để chạy THẬT code Laravel 5.6 của omegatest-prod,
# phục vụ golden-master test ở mức tin cậy cao nhất (không phải port lại logic).
# Tham khảo Dockerfile gốc trong docs/HUONG-DAN-DEPLOY-VPS.md của omegatest-prod.
FROM php:7.2-cli

# Debian buster đã hết vòng đời, kho apt gốc không còn hoạt động -> chuyển sang archive
RUN set -eux; \
    sed -i 's|deb.debian.org|archive.debian.org|g; s|security.debian.org|archive.debian.org|g; \
            /buster-updates/d' /etc/apt/sources.list; \
    echo 'Acquire::Check-Valid-Until "false";' > /etc/apt/apt.conf.d/99no-check-valid

RUN apt-get update && apt-get install -y --no-install-recommends \
        git unzip zip libzip-dev libxml2-dev libssl-dev libcurl4-openssl-dev \
    && rm -rf /var/lib/apt/lists/*

RUN docker-php-ext-install -j"$(nproc)" pdo_mysql mysqli zip bcmath mbstring soap

# mongodb 1.9.2 là bản cuối hỗ trợ PHP 7.2 (chỉ cần để composer install qua được
# ràng buộc ext-mongodb của jenssegers/mongodb, test này không thật sự dùng Mongo)
RUN pecl install mongodb-1.9.2 && docker-php-ext-enable mongodb

COPY --from=composer:2.2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html
