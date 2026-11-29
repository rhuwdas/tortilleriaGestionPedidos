FROM php:8.4-apache

# Instalar dependencias del sistema (para intl y para que Composer descomprima paquetes)
RUN apt-get update && apt-get install -y \
    libicu-dev \
    zip \
    unzip \
    git \
    && rm -rf /var/lib/apt/lists/*

# Instalar extensiones de PHP
RUN docker-php-ext-install mysqli pdo pdo_mysql intl

# Instalar Composer de forma permanente desde su imagen oficial
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

# Habilitar mod_rewrite de Apache
RUN a2enmod rewrite
