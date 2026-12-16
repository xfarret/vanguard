# Vanguard (Symfony)

Vanguard sauvegarde les fichiers et les bases de données de serveurs distants (Ubuntu, Debian) vers des destinations S3, SFTP ou locales. Les sauvegardes sont planifiées, journalisées et notifiées (e-mail, Slack, Teams, Discord, Pushover, Telegram, webhooks).

Cette branche (`symfony`) contient le portage de Vanguard vers **Symfony 8**. L'application Laravel d'origine reste en production jusqu'à la bascule. Le portage est en cours : voir [l'état d'avancement](#état-davancement).

Vanguard est un projet open source de [vanguardbackup/vanguard](https://github.com/vanguardbackup/vanguard), distribué sous licence AGPLv3.

## Prérequis

- PHP 8.4 ou plus, avec les extensions `intl`, `pdo_pgsql`, `redis`, `sodium` et `zip`
- Composer 2
- Docker et Docker Compose
- La [CLI Symfony](https://symfony.com/download)

Node.js n'est pas nécessaire : les assets passent par AssetMapper, et Tailwind par son binaire autonome.

## Installation

```sh
git clone -b symfony <url-du-dépôt> vanguard
cd vanguard
composer install
sh bin/install-git-hooks
docker compose up -d --wait
sh docker/garage/init.sh
symfony console doctrine:database:create --if-not-exists
symfony console doctrine:migrations:migrate --no-interaction
symfony serve -d
```

L'application répond sur http://127.0.0.1:8010. La sonde http://127.0.0.1:8010/up renvoie `OK`.

Les secrets locaux (clés d'API, DSN réels) vont dans `.env.local`, qui n'est pas versionné. `.env` ne contient que des valeurs par défaut.

### Base de données

Symfony travaille sur le schéma de la base Laravel, repris tel quel. Pour développer avec des données réelles, recharger la base locale depuis une base Laravel :

```sh
# depuis un dump de production (pg_dump -Fc) ou depuis l'URL d'une base Laravel locale
sh bin/refresh-local-db chemin/vers/production.dump
```

Le script remplace la base locale, joue les migrations, met toutes les tâches en pause, puis lance la reprise `app:import-from-laravel`. Les secrets (clés S3, mots de passe) restent chiffrés au format de Laravel : `.env.local` doit contenir l'`APP_KEY` de la base copiée.

```sh
LARAVEL_APP_KEY=base64:…   # APP_KEY de l'application Laravel dont vient la base
```

## Services locaux

`docker compose up -d --wait` démarre les services du fichier `compose.yaml` (et de `compose.override.yaml` en développement) :

| Service | Rôle |
| --- | --- |
| `database` | PostgreSQL 17 (base `vanguard`) |
| `redis` | Redis 7 : files Messenger, verrous, cache |
| `mercure` | Diffusion en temps réel vers le navigateur |
| `mailer` | Mailpit : capture les e-mails envoyés |
| `garage` | Destination S3 de test (bucket `vanguard-backups`) |
| `sftp` | Destination SFTP de test (utilisateur `vanguard`, dossier `upload`) |

Docker choisit les ports publiés, pour éviter les conflits avec d'autres projets. La CLI Symfony les transmet à l'application sous forme de variables d'environnement (`DATABASE_URL`, `REDIS_URL`, `MAILER_DSN`…). Il faut donc lancer les commandes avec `symfony console` et `symfony php`, pas avec `bin/console` seul.

- Voir les adresses : `symfony var:export --multiline`
- Interface de Mailpit : `symfony open:local:webmail`
- Arrêter les services : `docker compose stop`

## Commandes utiles

| Commande | Effet |
| --- | --- |
| `symfony serve -d` | Démarre le serveur web (port 8010) et Tailwind en mode `--watch` |
| `symfony server:stop` | Arrête le serveur web |
| `symfony server:log` | Affiche les logs du serveur |
| `symfony console messenger:consume async -vv` | Lance un worker (la planification s'y ajoutera à l'étape 3) |
| `symfony php bin/phpunit` | Lance les tests |
| `symfony console tailwind:build` | Compile les styles |

## Qualité du code

| Outil | Règle | Commande |
| --- | --- | --- |
| PHP CS Fixer | PSR-12 et `declare(strict_types=1)` | `vendor/bin/php-cs-fixer fix` |
| PHPStan | niveau 8 dans `phpstan.dist.neon`, jamais sous 3 | `vendor/bin/phpstan analyse` |
| Rector | PHP 8.4, Symfony, Doctrine, PHPUnit | `vendor/bin/rector process --dry-run` |
| Deptrac | isolation des modules (voir plus bas) | `vendor/bin/deptrac analyse` |
| PHPUnit | tests unitaires et fonctionnels | `symfony php bin/phpunit` |

PHPStan lit le conteneur compilé : lancer `symfony console cache:warmup` après un changement de configuration.

### Hooks Git

`sh bin/install-git-hooks` active les hooks du dossier `.husky/`, sans Node.js. Avant chaque commit, `.husky/pre-commit` vérifie :

1. le mode strict : chaque fichier PHP commence par `declare(strict_types=1)` ;
2. le style de code (PSR-12) ;
3. l'analyse statique PHPStan, au niveau du projet et jamais en dessous du niveau 3 ;
4. tous les tests unitaires et fonctionnels.

Les tests ont besoin des services Docker. Pour passer outre exceptionnellement : `HUSKY=0 git commit …`.

### Intégration continue

`.github/workflows/symfony-ci.yml` s'exécute à chaque push sur la branche `symfony`, sauf quand seule la documentation change, et à la demande depuis l'onglet Actions. Il lance l'audit des dépendances, les lints Symfony, PHP CS Fixer, PHPStan, Rector, Deptrac et PHPUnit, avec PostgreSQL 17 et Redis.

La CI n'utilise pas de conteneurs : PostgreSQL et Redis sont installés par apt, pour ne pas dépendre des limites de Docker Hub. Un push annule l'exécution précédente de la même branche, et une exécution est arrêtée au bout de 15 minutes.

## Organisation du code

Le code suit les conventions de Symfony (`src/Controller`, `src/Entity`, `src/Repository`…), avec deux modules isolés :

- `src/BackupEngine/` : le moteur de sauvegarde (connexion SSH, archives, envoi vers les destinations) ;
- `src/Orchestrator/` : la planification dynamique des tâches, à partir de Symfony Scheduler et Messenger.

Ces deux modules ne dépendent d'aucune autre classe de l'application, pour pouvoir devenir des bundles. Deptrac vérifie cette règle.

## Migration depuis Laravel

### Code de référence

Le code Laravel reste la référence du portage. Il est consultable dans `laravel-legacy/`, une copie de travail détachée de la branche `upgrade13`, ignorée par Git :

```sh
git worktree add --detach laravel-legacy upgrade13           # création
git fetch && git -C laravel-legacy checkout --detach upgrade13  # mise à jour
```

Ce dossier n'est jamais modifié, et il sera supprimé après la bascule (`git worktree remove laravel-legacy`).

### Documentation

| Document | Contenu |
| --- | --- |
| [docs/migration-symfony.md](docs/migration-symfony.md) | L'étude et les raisons de chaque choix |
| [docs/migration-symfony-todo.md](docs/migration-symfony-todo.md) | Le plan d'action, étape par étape, et les décisions |
| [docs/inventaire-laravel.md](docs/inventaire-laravel.md) | Ce que fait le code Laravel sans que ce soit évident |
| [docs/matrice-parite.md](docs/matrice-parite.md) | Les tests Laravel et l'étape qui porte chacun d'eux |
| [docs/orchestrateur-analyse.md](docs/orchestrateur-analyse.md) | L'analyse de l'orchestrateur |

### État d'avancement

| Étape | Contenu | État |
| --- | --- | --- |
| 0 | Inventaire et socle Symfony | terminé |
| 1 | Doctrine et reprise des données | en cours |
| 2 | Moteur de sauvegarde | à faire |
| 3 | Orchestrateur et planification | à faire |
| 4 | Notifications, Mercure, workers | à faire |
| 5 | Sécurité (connexion, 2FA, OAuth) | à faire |
| 6 | API (API Platform) | à faire |
| 7 | Interface (Twig, Live Components) | à faire |
| 8 | Recette, répétition et bascule | à faire |

La bascule est unique : la version Symfony est déployée dans un nouveau répertoire du serveur, nginx pointe dessus, et la version Laravel est désactivée. Les deux versions ne tournent jamais en même temps.

## Licence

Vanguard est distribué sous licence [AGPLv3](LICENSE).
