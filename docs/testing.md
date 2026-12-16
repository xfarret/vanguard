# Lancer les tests

La suite utilise `RefreshDatabase`, qui **supprime toutes les tables** au démarrage.
Elle doit donc tourner sur une base dédiée, jamais sur la base de développement.

## Mise en place (une fois)

1. Démarrer la base de test (PostgreSQL 17.6, conteneur `vanguard_testing_db`, port `127.0.0.1:5445`) :

   ```sh
   docker compose -f compose.testing.yaml up -d --wait
   ```

2. Créer `.env.testing` à partir de `.env`. Laravel le charge automatiquement pendant les tests (`APP_ENV=testing`). Ce fichier est ignoré par git, car il contient `APP_KEY`.

   ```sh
   sed -E \
     -e 's/^APP_ENV=.*/APP_ENV=testing/' \
     -e 's/^DB_HOST=.*/DB_HOST=127.0.0.1/' \
     -e 's/^DB_PORT=.*/DB_PORT=5445/' \
     -e 's/^DB_DATABASE=.*/DB_DATABASE=vanguard_testing/' \
     -e 's/^DB_USERNAME=.*/DB_USERNAME=vanguard/' \
     -e 's/^DB_PASSWORD=.*/DB_PASSWORD=vanguard/' \
     .env > .env.testing
   ```

## Lancer

```sh
php artisan test
```

## Garde-fou

`tests/TestCase.php` refuse de lancer les tests si le nom de la base ne se termine pas par `_testing`. Les exécutions parallèles ajoutent `_test_<n>`, ce qui est également accepté, tout comme une base SQLite `:memory:`. Si `.env.testing` manque, les tests échouent immédiatement au lieu de vider la base de développement.

La CI utilise elle aussi une base `vanguard_testing` (`.env.example.ci` et les workflows).

Chaque processus de test travaille aussi dans son propre dossier temporaire (`/tmp/vanguard-tests-<pid>`, supprimé à la fin) :

- **clés SSH** : `storage_path()`, `app.ssh.*` et la clé par défaut de `ServerConnectionManager` y pointent. Les tests qui génèrent, déplacent ou suppriment des clés (`test_create_keys()`, `vanguard:generate-ssh-key`) ne touchent donc jamais `storage/app/ssh` ;
- **caches** : config, routes, événements, vues compilées et manifeste blade-icons. `vanguard:refresh`, testé pour de vrai, lance `config:cache` et `optimize` : écrit dans `bootstrap/cache`, ce cache de la config de test était ensuite lu par l'application de dev.

## Gérer le conteneur

| Action | Commande |
|---|---|
| Arrêter | `docker compose -f compose.testing.yaml down` |
| Remettre à zéro (supprime le volume) | `docker compose -f compose.testing.yaml down -v` |
| Ouvrir `psql` | `docker exec -it vanguard_testing_db psql -U vanguard vanguard_testing` |
