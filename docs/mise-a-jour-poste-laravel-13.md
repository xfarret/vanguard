# Mettre à jour un poste de développement de Laravel 11 à Laravel 13

Cette procédure s'adresse à un poste qui a déjà le projet en Laravel 11 (branche `main`) et qui passe sur la branche de l'upgrade (`upgrade13`).

Pour le détail de l'upgrade (paquets, choix techniques), voir [upgrade-laravel-13.md](upgrade-laravel-13.md) et [upgrade-laravel-13-todo.md](upgrade-laravel-13-todo.md).

## Ce qui change

| Partie                   | Changement                                                                                       |
| ------------------------ | ------------------------------------------------------------------------------------------------ |
| **PHP / Composer**       | Laravel 13, Livewire 3.6, Pest 4, Larastan 3, Rector 2, two-factor 4.1 et d'autres paquets       |
| **Base de données**      | 4 nouvelles migrations (index two-factor, SFTP, connexion aux bases)                             |
| **`.env`**               | une nouvelle variable optionnelle : `BACKUP_JOB_TIMEOUT`                                         |
| **Front (npm)**          | **rien** : `package.json` et `package-lock.json` sont identiques à `main`                        |

## Prérequis

| Outil        | Version                                                                                                                                                   |
| ------------ | --------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **PHP**      | 8.3 minimum, **et sans faille connue** : 8.3.37+, 8.4.28+ ou 8.5.13+ (voir [PHP refusé par Composer](#php-refusé-par-composer-roavesecurity-advisories)) |
| **Composer** | 2.x à jour (`composer self-update`)                                                                                                                       |
| **Node.js**  | 22 (version utilisée par la CI). Vite 6 demande au minimum 18, 20.19 ou 22.12                                                                             |
| **npm**      | celui fourni avec Node 22 (npm 10 ou plus)                                                                                                                |

Pour vérifier :

```sh
php -v
composer --version
node -v
npm -v
```

## 1. Récupérer la branche

```sh
git fetch
git checkout upgrade13
git pull
```

Le hook Husky `post-merge` lance `composer install` et `npm install` après un `git pull` si `composer.json` ou `package.json` ont changé. Il ne se déclenche pas sur un `git checkout` : lancez donc les étapes suivantes à la main.

## 2. Dépendances PHP

```sh
composer install
```

`composer install` suit le `composer.lock` de la branche. **Ne lancez pas `composer update`** : il changerait les versions validées pendant l'upgrade.

Si Composer refuse l'installation, voir [Problèmes Composer](#problèmes-composer).

## 3. Fichier `.env`

Comparez votre `.env` à `.env.example`. La seule nouveauté est optionnelle :

```dotenv
### BACKUPS ###
# Durée maximale d'une sauvegarde, en secondes (dump, chiffrement et envoi).
BACKUP_JOB_TIMEOUT=1800
```

Pas besoin de définir `SESSION_COOKIE`, `CACHE_PREFIX` ni `REDIS_PREFIX` : les fichiers de `config/` les fixent déjà. Les sessions en cours ne sont donc pas perdues.

## 4. Caches et migrations

```sh
php artisan optimize:clear
php artisan migrate
```

`optimize:clear` vide les caches de configuration, de routes, de vues et d'événements générés avec Laravel 11. Sans ça, l'application peut charger une ancienne config en cache.

Migrations ajoutées :

- `2026_12_10_000000_add_unique_index_to_two_factor_authentications_table`
- `2026_12_11_000000_add_database_username_to_remote_servers_table`
- `2026_12_15_000000_add_sftp_columns_to_backup_destinations_table`
- `2026_12_16_000000_add_database_connection_columns_to_backup_tasks_table`

Si Horizon ou Reverb tournent, redémarrez-les pour qu'ils chargent le nouveau code :

```sh
php artisan horizon:terminate
# puis relancer Reverb (php artisan reverb:start)
```

## 5. Dépendances front (npm)

Le front n'a pas changé, mais il faut un `node_modules` propre et cohérent avec le `package-lock.json`. Utilisez **`npm ci`** plutôt que `npm install` :

```sh
npm ci
```

`npm ci` supprime `node_modules`, puis installe exactement ce qui est dans `package-lock.json`, sans le modifier. `npm install`, lui, peut réécrire le lock et laisser traîner des paquets d'une ancienne installation.

Ensuite, selon le besoin :

```sh
npm run dev     # serveur Vite avec rechargement à chaud, à laisser tourner
npm run build   # compile les assets dans public/build
```

Un build réussi se termine ainsi :

```text
✓ 131 modules transformed.
public/build/manifest.json  ...
✓ built in 2.76s
```

Si npm pose problème, voir [Problèmes npm](#problèmes-npm).

## 6. Vérifier

```sh
php artisan about        # doit afficher Laravel Version 13.x
php artisan test         # tests sur la base dédiée, voir testing.md
```

Puis, dans le navigateur : se connecter (avec la 2FA si elle est active), ouvrir la liste des sauvegardes et vérifier que les icônes s'affichent.

## Récapitulatif

```sh
git fetch && git checkout upgrade13 && git pull
composer install
php artisan optimize:clear
php artisan migrate
npm ci
npm run build          # ou npm run dev
php artisan about
```

---

## Problèmes Composer

### PHP refusé par Composer (`roave/security-advisories`)

```text
- php is present at version 8.5.4 and cannot be modified by Composer
- roave/security-advisories dev-latest conflicts with php <8.2.36|>=8.3,<8.3.37|>=8.4,<8.4.28|>=8.5,<8.5.13.
```

**Cause** : `roave/security-advisories` bloque toute version qui a une faille connue, y compris celle de PHP. Ici, votre PHP local est trop ancien dans sa branche.

**Cas du PHP d'Ubuntu (dépôts officiels, sans le PPA ondrej)** : Ubuntu ne change pas le numéro de version de PHP quand il corrige une faille. Il applique les correctifs sur la même version (ex. `8.5.4-0ubuntu1.8`, qui contient les correctifs de sécurité de décembre 2026). PHP est donc à jour, mais Composer ne voit que `8.5.4` et le bloque. Pour le vérifier :

```sh
apt-cache policy php8.5-cli          # Installé = Candidat : rien de plus récent
apt changelog php8.5-cli | head -30  # liste des CVE corrigées
```

Dans ce cas, demandez à Composer d'ignorer la contrainte sur PHP, de façon permanente, sur ce poste uniquement :

```sh
echo 'export COMPOSER_IGNORE_PLATFORM_REQ=php' >> ~/.zshrc   # ou ~/.bashrc
source ~/.zshrc
composer install
```

Gardez `sudo apt upgrade` à jour : c'est lui qui apporte les correctifs de sécurité.

**Autres installations (PPA ondrej, compilation, etc.)** : mettre PHP à jour.

```sh
sudo apt update
sudo apt install --only-upgrade 'php8.5*'   # ou php8.3* / php8.4* selon votre version
php -v
composer install
```

**Dépannage temporaire** si vous ne pouvez pas mettre PHP à jour tout de suite :

```sh
composer install --ignore-platform-req=php
```

Cette option désactive aussi la vérification `"php": "^8.3"` : ne l'utilisez que ponctuellement. Ne retirez pas `roave/security-advisories` du `composer.json` : il signale ici une vraie faille.

### Extension PHP manquante

```text
- laravel/framework v13.x requires ext-xxx * -> it is missing from your system.
```

Installez l'extension (`sudo apt install php8.5-xxx`), puis relancez `composer install`. Pour la liste des extensions requises : `composer check-platform-reqs`.

### Erreur au `post-autoload-dump` (`package:discover`)

Si `composer install` télécharge bien les paquets mais échoue sur `php artisan package:discover`, c'est souvent un cache Laravel 11 qui reste :

```sh
rm -f bootstrap/cache/*.php
composer install
```

## Problèmes npm

Comme le front n'a pas changé, les erreurs npm viennent presque toujours du poste (version de Node, ancien `node_modules`), pas du projet.

### Repartir d'une installation propre

C'est la première chose à essayer, quel que soit le message :

```sh
rm -rf node_modules
npm cache verify
npm ci
```

Ne supprimez pas `package-lock.json` : c'est lui qui fixe les versions validées.

### Version de Node trop ancienne

Symptômes : `SyntaxError: Unexpected token`, `crypto.getRandomValues is not a function`, `ERR_REQUIRE_ESM`, ou un avertissement `EBADENGINE` sur Vite.

```sh
node -v
```

Il faut Node 22. Avec `nvm` :

```sh
nvm install 22
nvm use 22
rm -rf node_modules && npm ci
```

### `Cannot find module @rollup/rollup-linux-x64-gnu` (ou `@esbuild/linux-x64`)

Bug connu de npm avec les dépendances optionnelles natives, souvent après une installation faite avec une autre version de Node ou sur un autre système.

```sh
rm -rf node_modules
npm ci
```

Si l'erreur revient, vérifiez que `npm config get omit` ne contient pas `optional`.

### `npm ci` refuse : lock non synchronisé

```text
npm ERR! `npm ci` can only install packages when your package.json and package-lock.json are in sync.
```

Vous avez des modifications locales. Vérifiez avec `git status`, puis restaurez les fichiers de la branche :

```sh
git checkout -- package.json package-lock.json
npm ci
```

### Erreur Husky au `prepare`

```text
husky - .git can't be found
```

Le script `prepare` installe les hooks Git. Lancez `npm ci` depuis la racine du dépôt Git. Pour installer sans les hooks : `npm ci --ignore-scripts`.

### `Vite manifest not found at: public/build/manifest.json`

Erreur affichée par Laravel dans le navigateur : les assets ne sont pas compilés. Lancez `npm run build`, ou laissez tourner `npm run dev`.

### `npm run dev` : page sans style ou assets en 404

- Vérifiez que `npm run dev` tourne toujours dans un terminal.
- Supprimez le fichier `public/hot` s'il reste d'une session `dev` arrêtée alors que vous voulez utiliser le build : `rm -f public/hot`.
- Si vous ouvrez le site par un autre nom d'hôte que `localhost` (Sail, Docker, domaine local), vérifiez `APP_URL` dans `.env`.

### Avertissements sans gravité

Ces messages n'empêchent pas le build :

- `Browserslist: browsers data (caniuse-lite) is 13 months old`
- `[baseline-browser-mapping] The data in this module is over two months old`
- `16 vulnerabilities` à la fin de `npm ci` : elles concernent surtout le serveur de développement Vite. Elles seront traitées à part. **Ne lancez pas `npm audit fix --force`**, qui peut changer de version majeure (Vite, Tailwind) et casser le build.
