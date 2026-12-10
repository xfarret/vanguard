# Todolist — montée Laravel 11 → 13

Suivi d'exécution du plan décrit dans [upgrade-laravel-13.md](upgrade-laravel-13.md).
Cocher au fil de l'eau (`[x]`). Estimation totale : **~5 j** (4 à 7 j).

## 0. Préparation — 0,5 j ✅ (2026-12-10)

- [x] Partir de la branche `upgrade13` à jour
- [x] `composer install` pour réaligner `vendor/` sur le lock (11.45.1 installé contre 11.46.1 dans le lock)
- [x] ~~Sauvegarder une copie de la base de développement~~ : sans objet, la base de dev avait déjà été vidée par les lancements de tests (voir ci-dessous)
- [x] **Isoler les tests de la base de développement** (non prévu au départ) : conteneur `vanguard_testing_db` (`compose.testing.yaml`), `.env.testing`, garde-fou dans `tests/TestCase.php`, base `vanguard_testing` en CI, cache de config supprimé (`php artisan config:clear`). Voir [testing.md](testing.md)
- [x] Corriger `Tests\Feature\Scripts\Livewire\CreateFormTest` (5 échecs) : vrai bug, le hook Livewire `updatedType()` était devenu `protected` dans `AbstractScriptForm`
- [x] Corriger `Tests\Feature\RemoteServers\Livewire\CreateRemoteServerFormTest` (1 échec) : test aligné sur le tunnel SSH (`username` et `port` requis seulement avec le tunnel)
- [x] Stabiliser `Tests\Unit\Models\UserTest` : la factory pouvait créer une suspension déjà expirée ; état `active()` utilisé ici et dans 3 autres fichiers de tests
- [x] Suite complète au vert : `php artisan test` → 1134 tests OK ; PHPStan et Duster OK
- [x] Revérifier sur Packagist les versions cibles listées dans l'étude (vérifiées le 2026-12-10, jour de l'étude)

## 1. Outillage, encore sous Laravel 11 — 0,5 à 1 j ✅ (2026-12-10)

- [x] `pestphp/pest` et `pestphp/pest-plugin-laravel` → 3.x (Pest 3.8.7, PHPUnit 11.5) ; suite au vert
  - `-W` a aussi monté les dépendances partagées, dont `laravel/framework` 11.46.1 → 11.57.2 (dernier correctif 11.x)
- [x] `larastan/larastan` → 3.x (PHPStan 2.4) ; monté en même temps que Rector 2 (Rector 1 exige PHPStan 1)
- [x] Corriger les 36 erreurs PHPStan 2 (aucune baseline, niveau 6 conservé) :
  - `?->` inutiles à gauche de `??`, PHPDoc imprécises (`list<string>`, génériques `BelongsToMany` / `LengthAwarePaginator`)
  - génération des créneaux horaires factorisée dans `App\Support\BackupTimes` (dupliquée 3 fois)
  - code mort retiré (`is_numeric` toujours vrai, `default` de `match` inatteignable, test `=== false` sur `openssl_random_pseudo_bytes`)
  - 3 patterns `ignoreErrors` devenus inutiles retirés ; traits inutilisés `ServerConnection\Concerns` exclus (`trait.unused`)
- [x] `rector/rector` → 2.x et `driftingly/rector-laravel` → 2.x ; `rector.php` adapté :
  - règles renommées (`SimplifyQuoteEscapeRector`, `SafeDeclareStrictTypesRector`), `WrapEncapsedVariableInCurlyBracesRector` retirée (couverte par Pint)
  - sets supprimés : `NAMING` abandonné, `EARLY_RETURN`/`INSTANCEOF` remplacés par leurs 4 règles, `PHP_80`…`PHP_84` → `LevelSetList::UP_TO_PHP_84`
  - `cacheClass()` retiré (cache fichier par défaut)
- [x] `./vendor/bin/rector --dry-run` propre — 21 nouvelles règles Rector 2 mises en `skip` (107 fichiers concernés, voir « Après »)
- [x] Hook pre-commit au vert (les 6 contrôles)
- [x] Commit : `chore: Upgrade quality tooling`

## 2. Laravel 12 — 1 à 1,5 j

### Dépendances
- [ ] `laravel/framework: ^12.0`
- [ ] Bloquer `livewire/livewire: ^3.6` (ne pas passer à Livewire 4)
- [ ] `laragear/two-factor: ^4.1`
- [ ] `diglactic/laravel-breadcrumbs: ^10.0`
- [ ] `afatmustafa/blade-hugeicons: ^2.1`
- [ ] `motomedialab/simple-laravel-audit: ^2.1`
- [ ] `danharrin/livewire-rate-limiting: ^2.0`
- [ ] `composer update -W` sans conflit (y compris `roave/security-advisories`)

### 2FA (risque principal)
- [ ] Republier la migration et la config de two-factor, les comparer à l'existant (Meta Model 2.0 en v3)
- [ ] Décider de l'option `throttle` (nouvelle en v4)
- [ ] `php artisan migrate` sur une copie de la base
- [ ] Recette : activation de la 2FA et QR code
- [ ] Recette : connexion avec un code TOTP
- [ ] Recette : codes de récupération
- [ ] Recette : appareils de confiance (jetons désormais hachés : revalidation attendue)
- [ ] Recette : middleware `EnforceTwoFactor`

### Autres vérifications
- [ ] Icônes Hugeicons : pas d'icône manquante dans les vues
- [ ] `HasUuids` sur `App\Models\Script` : UUIDv7 sans impact
- [ ] Fil d'Ariane (breadcrumbs) affiché sur toutes les pages
- [ ] Journal d'audit alimenté
- [ ] Suite de tests et PHPStan au vert
- [ ] Commit : `chore: Upgrade to Laravel 12`

## 3. Laravel 13 — 1 j

### Dépendances
- [ ] `laravel/framework: ^13.0`
- [ ] `laravel/tinker: ^3.0`
- [ ] Pest 4 ou 5, PHPUnit 12
- [ ] `composer update -W` sans conflit

### Configuration
- [ ] Comparer `config/` au squelette Laravel 13
- [ ] Définir `SESSION_COOKIE`, `CACHE_PREFIX` et `REDIS_PREFIX` avec les valeurs actuelles (`.env`, `.env.example`, `.env.example.ci`)
- [ ] Décider de `session.serialization` (`json` par défaut : invalide les sessions en cours)
- [ ] Vérifier `cache.serializable_classes` (le cache ne stocke que des scalaires et des tableaux)
- [ ] CSRF : garder `validateCsrfTokens` (alias déprécié) ou passer à `preventRequestForgery` dans `bootstrap/app.php`

### Vérifications
- [ ] Pagination : tags, backup tasks, remote servers, audit log, admin users
- [ ] `php artisan about` sans erreur
- [ ] Suite de tests et PHPStan au vert
- [ ] Commit : `chore: Upgrade to Laravel 13`

## 4. Recette fonctionnelle — 1 à 1,5 j

- [ ] Ajout d'un serveur distant sans tunnel SSH
- [ ] Ajout d'un serveur distant avec tunnel SSH
- [ ] Backup de fichiers vers S3
- [ ] Backup de fichiers en local
- [ ] Backup MySQL (y compris un dump avec beaucoup de commentaires en tête)
- [ ] Backup Postgres
- [ ] Backup chiffré avec mot de passe, puis sans mot de passe
- [ ] Rotation des fichiers de backup
- [ ] Scripts avant et après backup : création, édition, exécution
- [ ] Notifications : email, Discord, Slack, Teams, Telegram, Pushover
- [ ] Connexion OAuth : GitHub, GitLab, Bitbucket
- [ ] API REST et jetons Sanctum
- [ ] Horizon : jobs traités
- [ ] Reverb : logs de backup en direct
- [ ] Pulse et page Statistiques
- [ ] Administration : suspension et levée de suspension d'un utilisateur

## 5. Déploiement — 0,5 j

- [ ] Déployer en préproduction et refaire un backup de bout en bout
- [ ] Sauvegarder la base de production
- [ ] Prévenir les utilisateurs (revalidation des appareils de confiance, éventuelle déconnexion)
- [ ] `composer install --no-dev`, `php artisan migrate --force`, `php artisan optimize:clear`
- [ ] Redémarrer Horizon et Reverb
- [ ] Mettre à jour `VERSION` et `new_features.json`
- [ ] Taguer la release

## Après

- [ ] Ouvrir un chantier séparé pour Livewire 4
- [ ] Réévaluer les 21 règles Rector 2 mises en `skip` dans `rector.php` (107 fichiers : façade `Date`, `to_route()`, fonctions fléchées, `Queueable`, scopes `protected`…)
- [ ] Noter dans le README du fork qu'il diverge de l'upstream (Laravel 13 contre 11)
