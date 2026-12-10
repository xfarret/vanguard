# Montée de version Laravel 11 → 13 — étude

> **Statut :** étude uniquement, non réalisée.
> **Date :** 2026-12-10 — version de Vanguard étudiée : `1.13.2`.
> Les versions de paquets citées évoluent : les revérifier sur Packagist avant de lancer le chantier.

## Synthèse

| | |
|---|---|
| **Faisable ?** | Oui. Laravel 12 et 13 se résolvent en gardant Livewire 3. |
| **Effort estimé** | **~5 jours-homme** (fourchette 4 à 7 j) |
| **Risque principal** | `laragear/two-factor` 2 → 4 (2FA), sans guide d'upgrade publié |
| **Hors périmètre** | Livewire 4 (chantier séparé, ~2 à 4 j) |
| **Urgence** | Toute la branche Laravel 11.x est signalée par `roave/security-advisories` (conflit `laravel/framework <12.74`) : `composer update` va échouer. |

## État de départ

- `laravel/framework` 11.46.1 dans le lock, mais 11.45.1 installé dans `vendor/` → lancer `composer install` pour réaligner.
- Structure applicative déjà au format Laravel 11 (`bootstrap/app.php`, pas de `Kernel.php`).
- Carbon 3 déjà utilisé (3.10.3).
- PHP 8.4 en local (Laravel 13 compatible).
- Suite de tests (Pest, `php artisan test`, ~4 min) : **1126 OK / 7 échecs** préexistants sur `main` :
  - `Tests\Feature\Scripts\Livewire\CreateFormTest` ×5 — `BadMethodCallException`, probablement lié au refactor `AbstractScriptForm` (commit `42bb695`).
  - `Tests\Feature\RemoteServers\Livewire\CreateRemoteServerFormTest` ×1 — probablement lié au tunnel SSH (commit `fe3c0c2`).
  - `Tests\Unit\Models\UserTest` ×1 — semble instable (9 échecs au premier passage, 7 au second).

## Faisabilité des dépendances

Simulation `composer update -W --dry-run` sur une copie de `composer.json` :

| Scénario | Résultat |
|---|---|
| Laravel 12, `livewire/livewire: ^3.6` | ✅ résout (12.76) |
| Laravel 13, `livewire/livewire: ^3.6`, `laravel/tinker: ^3` | ✅ résout (13.46) |
| Sans contrainte Livewire | ✅ résout, mais tire Livewire 4 → **à éviter** dans ce chantier |

### Paquets bloquants à monter

| Paquet | Actuel → cible | Risque | Remarque |
|---|---|---|---|
| `laragear/two-factor` | 2.1 → **4.1** | 🔴 | v3 : migration passée à Meta Model 2.0. v4 : Laravel 12+ et PHP 8.3+, ajout d'un throttle optionnel. v4.1 : jetons « safe devices » stockés hachés (les appareils de confiance devront peut-être être revalidés). Pas d'`UPGRADE.md`. 17 fichiers concernés côté app. |
| `pestphp/pest` + PHPUnit | 2 → 4/5, PHPUnit 10 → 12/13 | 🟠 | Tests 100 % Pest, aucune annotation PHPUnit → impact limité attendu. |
| `larastan/larastan` | 2 → **3** (PHPStan 2) | 🟠 | Nouvelles erreurs probables au niveau 6 → baseline si besoin. |
| `rector/rector` + `driftingly/rector-laravel` | 1 → **2** | 🟡 | Adapter `rector.php`. |
| `diglactic/laravel-breadcrumbs` | 9 → 10 | 🟡 | |
| `motomedialab/simple-laravel-audit` | 1.4 → 2.1 | 🟡 | |
| `afatmustafa/blade-hugeicons` | 0.0.3 → 2.1 | 🟡 | Des noms d'icônes peuvent changer. |
| `danharrin/livewire-rate-limiting` | 1 → 2 | 🟢 | |
| `laravel/tinker` | 2 → **3** | 🟢 | Requis par Laravel 13. |

Les autres paquets (Horizon, Pulse, Reverb, Sanctum, Socialite, Sentry, Nightwatch, Pennant, Volt, Spotlight, Toaster) ne demandent qu'une montée mineure.

## Impact des breaking changes sur le code

Recherche dans `app/`, `config/`, `routes/`, `resources/views/`, `database/`, `tests/`.

**Non concernés :** `upsert`, `VerifyCsrfToken` / `withoutMiddleware`, `JobAttempted` / `QueueBusy`, `array_first` / `array_last`, `Schema::getTables`, `mergeIfMissing`, `Concurrency`, extensions de managers, règle de validation `image`. Le cache ne stocke que des scalaires et des tableaux (`serializable_classes = false` sans effet). Le disque `local` est configuré explicitement (`storage_path('app')`), donc le nouveau chemin par défaut ne s'applique pas.

**À traiter :**

- **Laravel 12 — `HasUuids` passe en UUIDv7** (`app/Models/Script.php`) : sans impact sauf si du code dépend du format v4.
- **Laravel 13 — préfixe de cache et nom du cookie de session** : définir `CACHE_PREFIX`, `REDIS_PREFIX` et `SESSION_COOKIE` dans l'environnement pour garder les valeurs actuelles, sinon tous les utilisateurs sont déconnectés au déploiement.
- **Laravel 13 — `session.serialization`** : la valeur par défaut passe à `json`. L'aligner invalide les sessions en cours.
- **Laravel 13 — protection CSRF** : `validateCsrfTokens` reste disponible sous forme d'alias déprécié. On peut passer à `preventRequestForgery` dans `bootstrap/app.php`.
- **Laravel 13 — pagination** : vérifier le rendu des 5 vues qui appellent `->links()`.

## Plan

| # | Étape | Contenu | Durée |
|---|---|---|---|
| 0 | **Préparation** | Branche `upgrade/laravel-13`. `composer install`. Corriger les 7 tests en échec pour partir d'une base verte. | 0,5 j |
| 1 | **Outillage** (encore sous Laravel 11) | Pest 3, Larastan 3, Rector 2 et `rector-laravel` 2. Adapter `rector.php` et `phpstan.neon.dist`, traiter ou mettre en baseline les nouvelles erreurs. | 0,5 à 1 j |
| 2 | **Laravel 12** | `laravel/framework: ^12`, `livewire/livewire: ^3.6`, montée des paquets bloquants. Republier et comparer la migration et la config de two-factor. Recette 2FA complète (activation, QR code, codes de récupération, appareils de confiance, `EnforceTwoFactor`). Vérifier les icônes. | 1 à 1,5 j |
| 3 | **Laravel 13** | `laravel/framework: ^13`, `laravel/tinker: ^3`, Pest 4/5, PHPUnit 12. Comparer les fichiers `config/` au squelette Laravel 13 (cache, session, CSRF). Fixer les préfixes et le cookie. Vérifier la pagination. | 1 j |
| 4 | **Recette fonctionnelle** | Backups fichiers et base de données (MySQL et Postgres) via SSH, avec et sans tunnel, vers S3 et local. Scripts avant et après backup, notifications (email, Discord, Slack, Teams, Telegram, Pushover), connexion OAuth, Horizon, Reverb (logs en direct), Pulse. | 1 à 1,5 j |
| 5 | **Déploiement** | Préproduction. Sauvegarde de la base, migrations, `php artisan optimize:clear`, redémarrage de Horizon et Reverb. Mise à jour de `VERSION` et `new_features.json`. | 0,5 j |
| | **Total** | | **4,5 à 6 j (~5 j)** |

## Facteurs de variation

- **Pour gagner du temps :** commande `/upgrade-laravel-v13` de Laravel Boost, ou Laravel Shift pour automatiser une partie des étapes 2 et 3.
- **Ce qui peut prolonger (jusqu'à ~7 j) :** surprises sur la migration two-factor (Meta Model 2.0), volume de nouvelles erreurs Larastan 3.
- **Livewire 4 :** exclu volontairement. Chantier séparé, à prévoir après (18 fichiers Volt, ~140 usages de `wire:` ou d'Alpine dans les vues).
- **Divergence avec l'upstream :** `vanguardbackup/vanguard` est toujours en Laravel 11 (dernière version 1.13.1). Après cette montée de version, synchroniser le fork avec l'upstream coûtera plus cher.

## Références

- Guide de montée de version Laravel 12 : https://laravel.com/docs/12.x/upgrade
- Guide de montée de version Laravel 13 : https://laravel.com/docs/13.x/upgrade
- Versions publiées de Laragear TwoFactor : https://github.com/Laragear/TwoFactor/releases
