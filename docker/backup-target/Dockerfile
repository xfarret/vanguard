# Serveur à sauvegarder, pour le développement et les tests d'intégration du moteur :
# SSH (clé de Vanguard, var/ssh/key.pub), PostgreSQL 17, client MariaDB, zip, openssl, xxd.
FROM public.ecr.aws/docker/library/postgres:17

RUN apt-get update \
    && apt-get install -y --no-install-recommends openssh-server zip xxd openssl mariadb-client \
    && rm -rf /var/lib/apt/lists/* \
    && mkdir -p /run/sshd \
    && useradd --create-home --shell /bin/bash vanguard \
    # La clé publique vient d'un dossier monté, qui appartient à l'utilisateur de l'hôte.
    && printf 'AuthorizedKeysFile /vanguard-ssh/key.pub\nPasswordAuthentication no\nStrictModes no\n' > /etc/ssh/sshd_config.d/vanguard.conf \
    # Fichiers à sauvegarder : un dossier simple et un projet Laravel (exclusions, lien symbolique).
    && mkdir -p /srv/site/images /srv/laravel/app /srv/laravel/vendor/acme /srv/laravel/node_modules/left-pad /srv/laravel/storage/logs \
    && echo '<h1>Vanguard</h1>' > /srv/site/index.html \
    && head -c 200000 /dev/urandom > /srv/site/images/photo.bin \
    && touch /srv/laravel/artisan /srv/laravel/composer.json /srv/laravel/package.json \
    && echo '<?php' > /srv/laravel/app/Kernel.php \
    && echo 'vendor' > /srv/laravel/vendor/acme/file.php \
    && echo 'module' > /srv/laravel/node_modules/left-pad/index.js \
    && echo 'log' > /srv/laravel/storage/logs/laravel.log \
    && ln -s /srv/site /srv/laravel/public-link \
    && chown -R vanguard:vanguard /srv

COPY postgres-init.sql /docker-entrypoint-initdb.d/
COPY start.sh /usr/local/bin/start-backup-target

ENTRYPOINT ["start-backup-target"]
