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

## 2. Laravel 12 — 1 à 1,5 j ✅ (2026-12-10, sauf vérification manuelle du QR code)

### Dépendances
- [x] `laravel/framework: ^12.0` → 12.76.0 (puis 12.77.0 avec la mise à jour de sécurité)
- [x] Bloquer `livewire/livewire: ^3.6` (ne pas passer à Livewire 4) → 3.8.14
- [x] `laragear/two-factor: ^4.1` (avec `laragear/meta-model` 3)
- [x] `diglactic/laravel-breadcrumbs: ^10.0` (seul changement : abandon de Laravel 8/9)
- [x] `afatmustafa/blade-hugeicons: ^2.1`
- [x] `motomedialab/simple-laravel-audit: ^2.1` (enregistre le guard ; migration additive `guard` nullable fournie par le paquet)
- [x] `danharrin/livewire-rate-limiting: ^2.0`
- [x] `composer update -W` sans conflit (y compris `roave/security-advisories`)

### 2FA (risque principal)
- [x] Comparer la migration et la config de two-factor : l'appel `TwoFactorAuthentication::migration(closure)` reste compatible ; seule différence de schéma, un index unique `two_factor_authenticatable_unique` (v4.1)
- [x] Migration `2026_12_10_000000_add_unique_index_to_two_factor_authentications_table` : ajoute l'index aux bases existantes, ne fait rien s'il existe, et en cas de doublons journalise un avertissement au lieu d'échouer (3 cas testés)
- [x] Option `rate_limit` (nouvelle en v4) ajoutée à `config/two-factor.php`, désactivée ; `login.flash => false` conservé (Livewire)
- [x] `php artisan migrate` sur une copie de la base (base de test)
- [ ] Recette manuelle : activation de la 2FA et scan du QR code avec une vraie application
- [x] Recette : connexion avec un code TOTP (test automatisé)
- [x] Recette : codes de récupération, y compris le refus d'un code déjà utilisé (nouveau test)
- [x] ~~Recette : appareils de confiance~~ : sans objet, `safe_devices` est désactivé dans la config
- [x] Recette : middleware `EnforceTwoFactor` (tests automatisés)

### Autres vérifications
- [x] Icônes Hugeicons : les 137 noms utilisés (et les noms dynamiques) existent dans la v2
- [x] `HasUuids` sur `App\Models\Script` : UUIDv7 sans impact (colonne `uuid`, rien ne dépend de la v4)
- [x] Fil d'Ariane (breadcrumbs) affiché sur toutes les pages (tests de rendu)
- [x] Journal d'audit alimenté
- [x] Tests corrigés : `UniqueScheduledTimePerRemoteServerTest` mockait toute la façade `Auth`, incompatible avec l'audit v2 → `actingAs()`
- [x] Rector (types génériques `HasOne`, types de closures) et PHPStan (2 `ignoreErrors` obsolètes retirés)
- [x] Suite de tests (1135) et PHPStan au vert
- [x] Commit : `chore: Upgrade to Laravel 12`
- [x] **Mise à jour de sécurité** (non prévue au départ) : `composer audit` signalait des failles antérieures au chantier (`phpseclib` 3.0.47 utilisé par tous les backups SSH, `laravel/reverb` 1.6.1, `aws-sdk-php`, `psysh`…). `composer update` dans les contraintes : `phpseclib` 3.0.59, Reverb 1.15, Laravel 12.77, `firebase/php-jwt` 7 ; `composer audit` propre. Correctifs de style imposés par les nouvelles versions de Pint et Duster
- [x] Commit : `chore: Update dependencies for security fixes`

## 3. Laravel 13 — 1 j ✅ (2026-12-11)

### Dépendances
- [x] `laravel/framework: ^13.0` → 13.46.0
- [x] `laravel/tinker: ^3.0` → 3.2.0
- [x] Pest 4 (4.7.8), PHPUnit 12 (12.5)
- [x] `barryvdh/laravel-debugbar` 3 → 4 (dev uniquement ; la v3 n'accepte pas Laravel 13, config non publiée)
- [x] `composer update -W` sans conflit ; Livewire reste en 3.8.14 ; `composer audit` propre

### Configuration
- [x] Comparer `config/` au squelette Laravel 13 (tous les fichiers du squelette existent déjà)
- [x] ~~Définir `SESSION_COOKIE`, `CACHE_PREFIX` et `REDIS_PREFIX`~~ : inutile, `config/session.php`, `config/cache.php` et `config/database.php` définissent déjà ces valeurs ; les nouveaux défauts de Laravel 13 ne s'appliquent pas, pas de déconnexion
- [x] `session.serialization` : explicitement `php` (comportement actuel ; `json` invaliderait toutes les sessions au déploiement)
- [x] `cache.serializable_classes` : explicitement `true` (comportement actuel). `false` casserait les cartes Laravel Pulse, qui mettent en cache des objets ; le code de Vanguard ne met en cache que des scalaires et tableaux
- [x] CSRF : `validateCsrfTokens` → `preventRequestForgery` dans `bootstrap/app.php` (strictement équivalent ; la vérification d'origine `Sec-Fetch-Site` s'applique dans les deux cas)

### Vérifications
- [x] Pagination : thème Tailwind de Livewire et vues Tailwind publiées, non concernées par le renommage des vues Bootstrap
- [x] `Js::from` n'échappe plus l'Unicode : sans impact (graphiques des statistiques, aucun test ne dépend de l'ancien format)
- [x] Aucun usage de `upsert`, `JobAttempted`, `QueueBusy`, fabriques `Str`, `withoutGlobalScope`
- [x] `php artisan about` sans erreur
- [x] Suite de tests (1135) et PHPStan au vert ; Rector et style propres
- [x] Commit : `chore: Upgrade to Laravel 13`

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
- [ ] Évaluer `cache.serializable_classes => false` (recommandé par Laravel 13) en listant les classes nécessaires à Pulse, puis `session.serialization => json`
- [ ] Réévaluer les 21 règles Rector 2 mises en `skip` dans `rector.php` (107 fichiers : façade `Date`, `to_route()`, fonctions fléchées, `Queueable`, scopes `protected`…)
- [ ] Noter dans le README du fork qu'il diverge de l'upstream (Laravel 13 contre 11)
