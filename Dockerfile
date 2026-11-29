# Étape 1 : dépendances PHP (Composer)
FROM composer:2 AS composer_builder
WORKDIR /app/
COPY composer.* ./
# Trois tentatives : un téléchargement depuis GitHub qui échoue en 504
# faisait tomber tout le build (nightly du 22/11/2026, issue #499).
RUN for attempt in 1 2 3; do \
        composer install --ignore-platform-reqs && exit 0; \
        echo "composer install : tentative $attempt en échec, nouvel essai dans 20 s"; sleep 20; \
    done; exit 1

# Étape 2 : build frontend (Vite)
# Produit le dossier /app/dist (JS/CSS minifiés + manifest.json hashé).
FROM node:26-alpine AS frontend_builder
WORKDIR /app/
COPY package.json package-lock.json* ./
RUN npm install --no-audit --no-fund
COPY . .
RUN npm run build

# Étape 3 : image PHP finale
FROM php:8.5-apache

# Installer les extensions PHP nécessaires
RUN apt-get update && apt-get install -y libpng-dev libjpeg-dev libfreetype6-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install gd mysqli pdo pdo_mysql \
    && rm -rf /var/lib/apt/lists/*

# mod_rewrite : requis pour les RewriteRule du .htaccess
# (mapping /pages/home.html -> /dist/pages/home.html etc.)
RUN a2enmod rewrite

# Copier les fichiers de notre site dans le conteneur
COPY . /var/www/html/
COPY --from=composer_builder /app/vendor /var/www/html/vendor
COPY --from=frontend_builder /app/dist /var/www/html/dist

# Photos des joueurs, écrites par Apache (issue #461). Exclues de l'image par
# .dockerignore : sans ces dossiers, l'envoi d'une photo échouait dans la stack
# E2E de la CI. Les stacks locales montent ici les dossiers du dépôt.
RUN mkdir -p /var/www/html/players_pics /var/www/html/players_pics_low \
    && chown www-data:www-data /var/www/html/players_pics /var/www/html/players_pics_low
