# Plan d'action : migration de Vanguard vers Symfony 8

Suivi d'exécution de l'étude [migration-symfony.md](migration-symfony.md).
Cocher au fil de l'eau (`[x]`). Estimation totale : **~62 à 94 jours-homme**.

## Règles du chantier

1. **Ce chantier ne touche que la branche `symfony`.** Les branches Laravel (`main` en production, `upgrade13` en préproduction) sont gérées à part, hors de ce plan. Le code Laravel n'y est que **lu**, comme référence.
2. **Pas de cohabitation.** La version Symfony est développée et testée **en local**, sur une copie de la base de production, aussi longtemps que nécessaire. Laravel reste seul en production jusqu'à la **bascule unique** (étape 8) : le code Symfony est déployé dans un nouveau répertoire du VPS, nginx pointe dessus, et le lien vers le code Laravel est désactivé.
3. **100 % Symfony.** Horizon et Reverb sont abandonnés : files d'attente avec Messenger, planification avec Scheduler, temps réel avec Mercure.
4. **La base de production est reprise telle quelle** à la bascule. Tout ce qui la transforme (migrations Doctrine, vérification des secrets, jour fixe des tâches hebdomadaires…) passe par des **commandes rejouables**, testées sur chaque nouvelle copie locale avant d'être lancées sur la production.
5. **Chaque étape a un critère de fin** (« Terminé quand »). On ne passe pas à l'étape suivante tant qu'il n'est pas rempli.
6. **Les tests Pest sont la spécification.** Pour chaque domaine porté, les comportements couverts par les tests Pest sont réécrits en tests Symfony.

## Vue d'ensemble

| Étape | Contenu                                     | Effort    | Dépend de | Jalon (en local, sauf le dernier)                |
| ----: | ------------------------------------------- | --------- | --------- | ------------------------------------------------ |
|     0 | Décisions et socle Symfony                  | 3 à 5 j   | —         |                                                  |
|     1 | Domaine Doctrine et reprise des données     | 6 à 9 j   | 0         |                                                  |
|     2 | Moteur de sauvegarde, découplé et porté     | 8 à 12 j  | 1         |                                                  |
|     3 | Planification des sauvegardes               | 2 à 4 j   | 1, 2      |                                                  |
|     4 | Notifications, logs en direct, workers      | 6 à 8 j   | 3         | **Jalon 1 : sauvegardes planifiées de bout en bout** |
|     5 | Sécurité et comptes                         | 6 à 10 j  | 1         |                                                  |
|     6 | API Platform                                | 6 à 9 j   | 5         | **Jalon 2 : API complète**                       |
|     7 | Interface                                   | 20 à 28 j | 5         | **Jalon 3 : parité fonctionnelle**               |
|     8 | Recette longue, répétition et bascule       | 5 à 8 j   | tout      | **Jalon 4 : Symfony en production**              |

Les étapes 6 et 7 peuvent avancer en parallèle si deux personnes travaillent sur le projet. La durée de la recette longue (étape 8) n'est pas comptée : c'est du temps calendaire, pas de l'effort de développement.

---

## 0. Décisions et socle Symfony : 3 à 5 j

### Décisions

- [x] **Interface** : **Twig + Live Components** (décidé le 2026-12-16)
- [x] **Emplacement du code** : **branche `symfony` de ce dépôt**, qui ne contient que le code Symfony (décidé le 2026-12-16)

    | Branche     | Rôle                                   | Dans ce chantier                   |
    | ----------- | -------------------------------------- | ---------------------------------- |
    | `main`      | production (Laravel 11)                | hors chantier, non modifiée        |
    | `upgrade13` | préproduction (Laravel 13)             | hors chantier, lue comme référence |
    | `symfony`   | développement (poste de développement) | **seule branche modifiée**         |

  - `symfony` n'est jamais fusionnée avec `main` ou `upgrade13`
- [x] **Planification** : **Symfony Scheduler, sans l'orchestrateur générique ni `CronTask`** (décidé le 2026-12-16, à la place de « orchestrateur intégré »). Le planning reste dans `backup_tasks`, et un schedule statique donne l'heure chaque minute. Voir l'étape 3
- [x] **Composants maison** : **aucun** pour le moment (décidé le 2026-12-16)
- [x] **Format de l'API** : **JSON actuel conservé, servi par API Platform** (décidé le 2026-12-16). Voir l'étape 6
- [x] **Fonctions** (décidé le 2026-12-16) :
  - abandonnées : **Spotlight**, **Pulse**, **page Experiments** (Pennant, aucune expérience définie)
  - gardées : **« Year in review »**, **vérificateur d'IP** de l'admin
  - reportée après la bascule : **bandeau des nouveautés** (`FetchNewFeatures`, `new_features.json`), voir [Après la migration](#après-la-migration)
- [x] **Hébergement** : **rien ne change** : même VPS, même base PostgreSQL, même Redis (décidé le 2026-12-16)
- [x] **Workers et temps réel** : **100 % Symfony**, Horizon et Reverb abandonnés (décidé le 2026-12-16). Voir l'étape 4
- [x] **Chiffrement des secrets** : **format et clé de Laravel conservés** (décidé le 2026-12-16). Symfony lit et écrit le format de `Crypt::encryptString()` avec l'`APP_KEY` de Laravel (`LARAVEL_APP_KEY`). Aucun rechiffrement à la bascule, et un retour arrière vers Laravel relit les secrets écrits par Symfony
- [x] **Mise en production** : **bascule unique, sans cohabitation**, après une longue période de tests en local. Nouveau répertoire sur le VPS, nginx pointé dessus, lien vers le code Laravel désactivé (décidé le 2026-12-16). Voir l'étape 8

### Inventaire avant de porter ✅ (2026-12-16)

Résultats : [inventaire-laravel.md](inventaire-laravel.md) et [matrice-parite.md](matrice-parite.md).

- [x] **Comportements implicites** des modèles : événements (`webhook_token`, audit automatique sur 6 modèles), chiffrement (dont `remote_servers.database_password`, chiffré à la main et parfois en clair), scopes, attributs calculés, relations polymorphes
- [x] **Règles métier dispersées** : compte suspendu, pause, une seule sauvegarde à la fois par serveur, heure unique par serveur, webhook, administrateurs, inscription
- [x] **Configuration globale** : middlewares, CSRF, 404 JSON des webhooks, admin, Sentry ; canaux temps réel (5 canaux Reverb → topics Mercure)
- [x] **Routes hors API** : 18 groupes de routes à porter avec les mêmes chemins (dont le webhook et les callbacks OAuth), 7 non portées
- [x] **Matrice de parité** : 145 fichiers de tests, 1 221 tests. 137 fichiers à réécrire, 3 remplacés, 3 reportés, 2 non portés

#### Décisions issues de l'inventaire

- [x] **Sauvegarde bloquée par une autre sauvegarde sur le même serveur** : **abandonnée, comme aujourd'hui** (décidé le 2026-12-16). Voir l'étape 3
- [x] **Données sensibles dans `audit_logs`** : **purgées** par `app:import-from-laravel`, et exclues de l'audit Symfony (décidé le 2026-12-16). Voir l'étape 1
- [x] **Heure unique par serveur** : **étendue aux tâches en cron personnalisé** (décidé le 2026-12-16). Voir l'étape 3

### Socle Symfony (terminé le 2026-12-16)

- [x] **Code Laravel de référence dans `laravel-legacy/`**, consultable à tout moment pendant le chantier, pour vérifier que le portage va dans le bon sens :
  - [x] Worktree Git **détaché** de `upgrade13` : `git worktree add --detach laravel-legacy upgrade13`. Détaché pour ne pas bloquer la branche `upgrade13` (elle reste utilisable ailleurs) et ne jamais la modifier
  - [x] `laravel-legacy/` ajouté au `.gitignore` de la branche `symfony` : il n'est jamais commité
  - [ ] Mise à jour quand `upgrade13` évolue : `git fetch` puis `git -C laravel-legacy checkout --detach upgrade13`, et noter les changements dans [Évolutions Laravel à reporter](#évolutions-laravel-à-reporter)
  - [x] Exclu de tous les outils Symfony : autoload Composer, PHPStan, Rector, style de code, Deptrac, PHPUnit (ils n'analysent que `src/`, `tests/`, `config/`…)
  - [x] Peut être lancé en local : `.env`, `vendor/`, `node_modules/` et les clés SSH de développement de l'ancienne racine y ont été déplacés (`php artisan --version` → Laravel 13.46)
  - [ ] Supprimé après la bascule : `git worktree remove laravel-legacy`
- [x] Sur la branche `symfony` : code Laravel retiré de la racine (en gardant `docs/`, `LICENSE`, `README.md`, `CODE_OF_CONDUCT.md`, `CONTRIBUTING.md`, `SECURITY.md`, `.github/` sans les workflows Laravel), squelette installé à la racine
- [x] **Symfony 8.2.2** (`symfony/skeleton` + `webapp`), PHP 8.4 ou plus. 8.2 n'est pas une version LTS (fin de maintenance en juillet 2027) : passer à 8.4 LTS (novembre 2027) avant ou peu après la bascule
- [x] Composants : Doctrine, Messenger (transport `async` sur Redis, `failed` sur Doctrine), Scheduler, Lock (Redis), RateLimiter, Uid, Mailer, Notifier, Mercure, Cache (Redis, nécessaire au Scheduler « stateful »), Monolog, Sentry (`SENTRY_DSN`, actif en prod seulement), Live Components et Twig Components
- [x] Environnement local (`compose.yaml` + `compose.override.yaml`, projet `vanguard-symfony`) : PostgreSQL 17, Redis 7, Mercure, Mailpit, **Garage** (l'image MinIO n'est plus publiée ; Garage est aussi celui de la production) et SFTP de test. Ports choisis par Docker, transmis par la CLI Symfony. Garage s'initialise avec `sh docker/garage/init.sh`
- [x] Serveur de développement : `symfony serve -d`, port **8010** (8000 est pris par Portainer), avec Tailwind en mode `--watch`
- [x] Front : **AssetMapper** (pas de Node) + `symfonycasts/tailwind-bundle` en **Tailwind 3.4** (thème et plugin `forms` repris de Laravel), Chart.js, Tippy et Clipboard dans l'import map
- [x] Outils de qualité : PHPStan niveau 8 (extensions Symfony, Doctrine, PHPUnit), PHP CS Fixer (**PSR-12** et `declare(strict_types=1)`), Rector (PHP 8.4, sets Symfony / Doctrine / PHPUnit), Deptrac (`src/BackupEngine/` isolé), `roave/security-advisories`
- [x] Premier code : sonde `/up` (même chemin que Laravel) et son test
- [x] CI : `.github/workflows/symfony-ci.yml` sur la branche `symfony` (audit, lint, style, PHPStan, Rector, Deptrac, base de test, Tailwind, PHPUnit), avec PostgreSQL et Redis
- [x] `AGENTS.md` (fourni par le squelette) adapté : contexte du projet, `laravel-legacy/`, isolation des modules, rédaction en français
- [x] **Conventions** : standards Symfony pour toute l'application (décision du 2026-12-16)
- [x] Hooks Git : `.husky/pre-commit` (mode strict `declare(strict_types=1)` dans chaque fichier PHP, style PSR-12, PHPStan au niveau du projet et jamais sous 3, tous les tests PHPUnit), activé sans Node par `sh bin/install-git-hooks`. Contournement exceptionnel : `HUSKY=0`
- [x] `README.md` réécrit pour la version Symfony (installation, services, qualité, hooks, migration)

**Terminé quand :** le socle tourne en local (application, base, Redis, Mercure, Mailpit) et la CI passe sur un projet vide.

---

## 1. Domaine Doctrine et reprise des données : 6 à 9 j ✅ (2026-12-16)

### Copie locale de la base de production

- [x] **Développement sur une base vierge** (décidé le 2026-12-16) : `symfony console foundry:load-fixtures dev` recrée la base par les migrations et charge un jeu de données (`tests/Story/DevelopmentStory.php`) branché sur les services Docker. La copie de la production ne sert qu'à la recette (étape 8)
- [x] Procédure de rafraîchissement, pour la recette : `sh bin/refresh-local-db <fichier.dump | URL de la base Laravel>`. Le script restaure la copie dans le PostgreSQL de Docker, marque la migration de référence comme jouée, joue les migrations suivantes, met les tâches en pause et lance `app:import-from-laravel`. Il utilise le `pg_dump` 17 de l'image Docker, car un `pg_dump` 18 produit des fichiers que `pg_restore` 17 ne lit pas. Le script vérifie la source (fichier existant au format custom, ou base joignable) avant de toucher à la base locale. Voir aussi [restore-postgresql-dump.md](restore-postgresql-dump.md)
- [ ] Désactiver les envois réels sur la copie :
  - [x] `MAILER_DSN` vers Mailpit (CLI Symfony)
  - [x] toutes les tâches de sauvegarde mises en pause par `bin/refresh-local-db`
  - [ ] flux de notification neutralisés : à faire avec l'étape 4, quand Symfony saura envoyer des notifications
- [x] Clé de chiffrement dans `.env.local` (`LARAVEL_APP_KEY`, jamais commitée) : une clé propre au poste pour la base vierge. Pour une copie de la production, il faudra l'`APP_KEY` de la production (étape 8)

### Entités, mappées sur les tables existantes

- [x] 18 entités dans `src/Entity/`, une par table reprise, avec leurs repositories. Colonnes, types, longueurs, valeurs par défaut et commentaires identiques au schéma Laravel
  - `User`, `RemoteServer`, `BackupDestination`, `BackupTask`, `BackupTaskData`, `BackupTaskLog`, `NotificationStream`, `BackupTaskNotificationStream` (table de liaison avec clé et horodatages), `Script` (UUID, liaison `backup_task_script`), `Tag`, `Taggable`, `PersonalAccessToken`, `ApiUsage`, `UserConnection`, `UserDismissal`, `UserSuspension`, `TwoFactorAuthentication`, `AuditLog`
- [x] Relations polymorphes : les colonnes `*_type` gardent le nom de classe Laravel (`App\Models\User`, `App\Models\BackupTask`), sans « morph map ». `Taggable` est une entité à clé composée (étiquette, type, identifiant)
- [x] Types : `inet` (adresses IP des utilisateurs) et `laravel_encrypted` (secrets, voir la décision sur le chiffrement) dans `src/Doctrine/Type/`
- [x] Comportements de l'inventaire :
  - `webhook_token` généré à la création (64 caractères alphanumériques, comme `Str::random(64)`)
  - horodatages `created_at` / `updated_at` remplis par Doctrine
  - scopes Eloquent remplacés par des méthodes de repository (`findNotPaused()`, `findReady()`, `findNeedingNotification()`, `findActive()`, `hasSuspendedAccount()`…), qui prennent l'heure dans l'horloge Symfony
  - `NotificationStream` : les colonnes `receive_*_notifications` restent des dates utilisées comme booléens, comme dans Laravel
- [x] Journal d'audit (`src/Audit/AuditLogger.php`) : écouteur Doctrine sur les 6 entités auditées, même format que le paquet Laravel (`message` « BackupTask Created », `context` avec `id`, `class`, attributs ou `old` / `new`, `ip_address` ou « console », `guard`, `user_id`). Colonnes exclues : celles de Laravel, plus `password`, `remember_token`, les colonnes chiffrées et les jetons
- [ ] Méthodes métier restantes (exécution, webhook, URL du webhook…) : portées avec les étapes 2 à 6, au moment où elles servent

### Schéma

- [x] Migration de référence `Version20261216000000` : le schéma Laravel des 19 tables reprises, extrait avec `pg_dump --schema-only` d'une base à jour des migrations de `upgrade13`. Marquée comme jouée sur une copie (et en production), exécutée seulement sur une base vide (tests, CI)
- [x] Migration d'alignement `Version20261216000100`, jouée à la bascule et compatible avec Laravel en cas de retour arrière :
  - séquences `serial` remplacées par des colonnes `IDENTITY` (attendues par Doctrine DBAL 4), qui repartent du plus grand identifiant existant
  - colonnes `created_at` / `updated_at` de `backup_task_script` supprimées (jamais remplies par Laravel)
  - valeurs par défaut des colonnes `receive_*_notifications` supprimées (elles valaient l'heure de la migration Laravel, différente sur chaque base)
  - clé primaire sur `taggables`, index en double supprimé sur `two_factor_authentications`, table `messenger_messages`
- [x] Tables propres à Laravel (`jobs`, `cache`, `sessions`, `pulse_*`…) ignorées par Doctrine (`schema_filter`)
- [x] `doctrine:schema:validate` sans écart sur la copie locale et sur une base de test vide
- [ ] Les migrations Laravel ajoutées pendant le chantier sont notées dans [Évolutions Laravel à reporter](#évolutions-laravel-à-reporter) et reportées dans le mapping
- [ ] Migration de nettoyage (suppression des tables propres à Laravel) : déplacée dans [Après la bascule](#après-la-bascule), car un retour arrière vers Laravel a besoin de ces tables (`migrations`, `jobs`, `sessions`…)

### Commande de reprise `app:import-from-laravel`

Commande **rejouable** (sans effet si elle a déjà été lancée), exécutée sur chaque nouvelle copie locale, puis une seule fois sur la production à la bascule. Chaque étape est une classe de `src/LaravelImport/Step/`, dans sa propre transaction. `--dry-run` affiche ce qui serait fait sans rien écrire. Les étapes suivantes du plan en ajoutent :

- [x] Vérification des secrets (au lieu du rechiffrement, voir la décision) : chaque valeur chiffrée doit se déchiffrer avec `LARAVEL_APP_KEY`, sinon la commande échoue et liste les valeurs illisibles
  - `backup_destinations` : `s3_access_key`, `s3_secret_key`, `s3_bucket_name`, `custom_s3_endpoint`
  - `backup_tasks.encryption_password`, `remote_servers.database_password`
  - `two_factor_authentications` : `shared_secret`, `recovery_codes`
- [x] Jour fixe des tâches hebdomadaires (étape 3)
- [x] Purge des données sensibles de `audit_logs.context` : valeurs remplacées par `[encrypted]`, le marqueur que la page d'audit de Laravel affiche déjà. Clés : `password`, `remember_token`, `two_factor_verified_token`, colonnes chiffrées, `webhook_token`, à la racine et dans `old` / `new`
- [x] `remote_servers.database_password` : les valeurs restées en clair sont chiffrées (format Laravel, lisible par les deux applications)
- [x] `webhook_token` : jetons manquants générés (remplace le remplissage à la lecture de Laravel)
- [x] Journal de ce qui a été fait, et code de sortie non nul en cas d'erreur

### Tests

- [x] `zenstruck/foundry` (fabriques, dans `tests/Factory/`) et `dama/doctrine-test-bundle` (chaque test dans une transaction annulée). La base de test est créée par les migrations, donc avec le schéma Laravel
- [x] Chiffreur compatible Laravel, testé contre une valeur chiffrée par `Illuminate\Encryption\Encrypter`
- [x] Entités (jeton de webhook, horodatages, scripts, flux de notification, secrets chiffrés en base), repositories, audit, reprise rejouable

**Terminé quand :** sur une copie fraîche, `doctrine:migrations:migrate` puis `app:import-from-laravel` passent sans erreur, toutes les entités se chargent, secrets compris, et les tests de repository passent. Atteint sur une base vierge (2026-12-16). La même vérification sur une copie de la production est reportée à la recette (étape 8).

---

## 2. Moteur de sauvegarde, découplé et porté : 8 à 12 j ✅ (2026-12-16)

Le moteur est porté directement dans Symfony, en le découplant au passage. Le code de référence est `app/Services/Backup` sur `upgrade13` (lu, non modifié).

### Isolation

- [x] Code dans `src/BackupEngine/` (namespace `App\BackupEngine`), qui **ne dépend d'aucune autre classe `App\`** et ne porte aucun attribut Symfony : ses réglages sont dans `config/services.yaml`. Règle vérifiée en CI par Deptrac
- [x] Entrée : `Model\BackupRequest` (serveur, base, chemins, destination, chiffrement, préfixe, rétention, fuseau du journal, scripts), construite hors du moteur par `App\Service\Backup\BackupRequestFactory` à partir d'une `BackupTask`. Sortie : `Model\BackupResult` (succès, journal, durée, taille, nom du fichier, erreur). Pas de tunnel SSH : le moteur Laravel n'en a pas, le tunnel n'existe que dans le formulaire des serveurs
- [x] `Psr\Log\LoggerInterface` à la place de la façade `Log`, `Psr\Clock\ClockInterface` pour l'heure
- [x] Pas d'envoi de mail dans le moteur : un échec est rendu dans le résultat, sans exception. L'e-mail d'échec et les notifications partent de l'application (étape 4)
- [x] Interface `BackupObserver` (au lieu de `BackupLogWriter`) : journal, serveur joignable, résultat des scripts, avancement. Implémentée par `App\Service\Backup\TaskLogObserver` (Doctrine). La diffusion Mercure s'y ajoutera à l'étape 4
- [x] Interface `Destination\DestinationFactory`, implémentée par `DefaultDestinationFactory` (S3, SFTP, local). Interfaces `Ssh\SshConnector` et `Ssh\SftpClient` pour remplacer phpseclib dans les tests

### Portage

- [x] `Tasks/*` → `BackupEngine` (déroulé et messages du journal identiques), `Backup.php` et `ScriptExecutionService` → `Remote\RemoteCommands`, `Destinations/*` → `Destination\{S3,Sftp,Local}Destination`, `Adapters/SFTPAdapter` et `Contracts` → `Ssh\*`, exceptions → `Exception\*`
- [x] `App\Service\Backup\BackupRunnerService` reprend ce que `AbstractBackupTask::handle()` enregistrait en base : statut, `backup_task_logs` (`successful_at`, `finished_at`), `last_run_at`, `last_script_update_at`, `backup_task_data` (durée, taille), sortie des scripts, serveur marqué en ligne
- [x] Dépendances : `phpseclib/phpseclib` 3 et `aws/aws-sdk-php` 3. Flysystem n'est pas installé : le moteur Laravel appelle déjà `S3Client` directement, et les adaptateurs Flysystem copient le fichier en entier avant de l'envoyer (voir les écarts). `phpstan/phpseclib-sftp.stub` corrige le type de `SFTP::put()`, dont le docblock oublie le mode `SOURCE_CALLBACK`
- [x] Commandes externes inchangées (`zip -rX`, `pg_dump -Fc -b`, `mysqldump` avec fichier d'options, `openssl enc` avec IV en tête), pour que les sauvegardes restent restaurables par [restore-postgresql-dump.md](restore-postgresql-dump.md). Même nom de fichier : `[préfixe_]backup_<id>_<AAAAMMJJHHMMSS>.<zip|dump|sql>`, l'heure dans `APP_TIMEZONE`
- [x] Timeout : les commandes longues (zip, dump, chiffrement) sont bornées par `BACKUP_JOB_TIMEOUT` (60 s au moins). Laravel les lançait sans limite et comptait sur Horizon pour arrêter le job. Messenger n'interrompt pas un message en cours, donc la limite est celle de la connexion SSH, et une commande interrompue fait échouer la sauvegarde
- [x] `vanguard:generate-ssh-key` : même clé que Laravel (RSA 4096, `SSH_PASSPHRASE`), chemin `SSH_PRIVATE_KEY_PATH` (`var/ssh/key` par défaut). En production : copier `storage/app/ssh/key*` de Laravel
- [x] Retrait de la clé de Vanguard d'un serveur (`RemoteCommands::removeAuthorizedKey()`, partie SSH de `RemoveSSHKeyService`). Le job et les mails viendront à l'étape 4
- [x] `app:backup:run <id>` : lance une tâche tout de suite et affiche son journal, pour tester le moteur sans worker

Écarts avec Laravel, tous couverts par des tests :

- la clé SSH déchiffrée est gardée par le connecteur. phpseclib met environ 15 secondes à déchiffrer une clé RSA 4096 au format OpenSSH (bcrypt_pbkdf en PHP, mesuré avec phpseclib 3.0.59 et PHP 8.5). Laravel payait ce coût à chaque connexion, un worker Symfony le paie une fois
- destination SFTP : le fichier passe du serveur sauvegardé à la destination par morceaux de 4 Mo (`SFTP::put()` en mode `SOURCE_CALLBACK`), sans fichier temporaire sur Vanguard. Laravel le téléchargeait en entier sur le disque avant de l'envoyer. Mesuré sur 100 Mo entre les conteneurs Docker : 74 Mo/s et 14 Mo de mémoire, contre 80 Mo/s et 100 Mo sur le disque. Flysystem n'aurait pas évité la copie : son adaptateur SFTP lit le fichier entier dans `php://temp`
- destination locale : le fichier est copié par `cp` sur le serveur, au lieu d'être téléchargé puis renvoyé sur le même serveur
- retrait de la clé SSH : Laravel passait la clé par `preg_quote()` à `sed`, qui lit `\+` comme un opérateur. Une clé contenant `+` (presque toutes les clés RSA) n'était jamais retirée. Le port lit `authorized_keys` par SFTP et retire les lignes qui contiennent la clé
- un échec d'envoi du script par SFTP est signalé (Laravel l'ignorait et exécutait un fichier absent)

### Tests

- [x] Tests unitaires **sans base de données** (`tests/Unit/BackupEngine/`, faux SFTP en mémoire, fausse destination, `MockHandler` du SDK AWS) : commandes identiques à celles des tests Laravel, déroulé et journal des sauvegardes, rotation, chiffrement, scripts, destinations
- [x] Tests d'intégration sur les services Docker (`tests/Integration/BackupEngine/`) : fichiers (projet Laravel avec scripts) vers SFTP, fichiers chiffrés vers Garage, PostgreSQL vers le disque du serveur, MariaDB sur un autre hôte vers Garage avec rotation. Ignorés quand les services ne tournent pas (CI)
- [x] **Non-régression** : le contenu des archives et des dumps est vérifié (`pg_restore -l`, entrées du zip, tables exclues), et une archive chiffrée est déchiffrée comme le fait Vanguard (16 premiers octets ignorés, PBKDF2-SHA256, 100 000 itérations, sans sel)
- [x] `BackupRunnerService` (base de test, sans Docker) et `app:backup:run` de bout en bout (avec Docker)

Services Docker ajoutés pour le développement et les tests : `backup-target` (serveur SSH sur le port 2223, PostgreSQL 17, client MariaDB, dossiers `/srv/site` et `/srv/laravel`) et `mariadb`. Le conteneur `sftp` accepte la clé de développement. Le jeu de données `dev` a trois tâches « (Docker) » qui s'exécutent pour de vrai.

**Terminé quand :** le moteur fait une sauvegarde complète de chaque type vers chaque destination depuis une commande Symfony de test, et la CI confirme qu'il ne dépend d'aucune autre partie de l'application. Atteint le 2026-12-16 (`app:backup:run` sur les tâches Docker, Deptrac sans violation).

Question ouverte : `zip` suit les liens symboliques vers des dossiers. L'exclusion des liens d'un projet Laravel (`--exclude='public/storage'`) ne vise que l'entrée du lien, pas son contenu : `storage/app/public` est archivé deux fois. Le port garde ce comportement en attendant une décision.

---

## 3. Planification des sauvegardes : 2 à 4 j ✅ (2026-12-16)

Décision du 2026-12-16 : l'orchestrateur générique ([orchestrateur-analyse.md](orchestrateur-analyse.md)) et sa table `cron_tasks` ne sont pas repris. Une `CronTask` aurait doublé le planning de chaque `BackupTask`, avec un écouteur pour garder les deux d'accord. Le planning reste dans `backup_tasks`, comme dans Laravel, et Symfony Scheduler ne fait que donner l'heure.

### Planning

- [x] Schedule statique `#[AsSchedule('backups')]` (`App\Scheduler\BackupSchedule`) : un message `RunDueBackupTasks` chaque minute, avec la minute prévue (`MessageContext::triggeredAt`). Remplace `vanguard:execute-scheduled-backup-tasks`
- [x] Schedule `stateful` (`config/packages/scheduler.yaml`), donc verrouillé : un seul worker le traite, et les minutes manquées pendant un arrêt sont rattrapées. Le handler ignore une minute de plus d'une heure, pour que les sauvegardes manquées pendant un long arrêt ne partent pas toutes ensemble
- [x] `App\Service\Backup\BackupScheduleService` : chaque mode devient une expression cron, en UTC. `daily` + `time_to_run_at` → `MM HH * * *` ; `weekly` → `MM HH * * <weekly_day>` ; `custom_cron_expression` → tel quel. Même bibliothèque que Laravel (`dragonmantank/cron-expression`)
- [x] `RunDueBackupTasksHandler` : tâches `ready` et sans pause, dues à la minute prévue. Met à jour `last_scheduled_weekly_run_at` des tâches hebdomadaires, que Laravel relirait en cas de retour arrière
- [x] Calcul de la prochaine exécution : `BackupScheduleService::nextRunAfter()`, pour l'interface et l'API

### Mode hebdomadaire

- [x] Migration Doctrine : `backup_tasks.weekly_day` (0 = dimanche à 6), ignorée par Laravel
- [x] Une nouvelle tâche hebdomadaire part le jour de sa création (UTC), sauf si un jour est donné
- [x] `app:import-from-laravel` fixe le jour des tâches existantes : celui de `last_scheduled_weekly_run_at`, sinon de `last_run_at`, sinon de `created_at`

### Exécution

- [x] `RunBackupTask`, routé sur le transport `backups` (`BACKUPS_TRANSPORT_DSN`), `max_retries: 0`
- [x] `RunBackupTaskHandler` : conditions de `BackupTask::run()` dans Laravel. Compte de l'utilisateur suspendu, tâche en pause, **autre sauvegarde en cours sur le même serveur** : la sauvegarde est **abandonnée et journalisée**, sans nouvel essai, comme aujourd'hui
- [x] Deux verrous (Lock, Redis) : un par tâche et un par serveur distant. Durée `BACKUP_JOB_TIMEOUT` + 300 s, prolongée à chaque ligne de journal et à chaque signe de vie de la sauvegarde
- [x] Remise à « prête » des tâches restées « en cours » sans signe de vie depuis `BACKUP_JOB_TIMEOUT` + 300 s (`vanguard:reset-inoperative-backup-tasks`), si aucun worker ne tient leur verrou. Faite chaque minute par `RunDueBackupTasksHandler`
- [x] `app:backup:run <id>` passe par `RunBackupTaskHandler` : mêmes conditions et mêmes verrous
- [x] Lancement manuel (bouton, API `POST backup-tasks/{id}/run`, webhook) : `App\Service\BackupTaskService` fait les contrôles de `RunBackupTaskController`, passe la tâche « en cours » et envoie `RunBackupTask`

### Heure unique par serveur

- [x] Contrainte `#[UniqueRunTimePerServer]` sur `BackupTask`, même message que `UniqueScheduledTimePerRemoteServer`. Pour **tous** les modes, cron personnalisé compris : une tâche est refusée si l'une de ses exécutions, sur les 366 prochains jours, tombe à la même minute qu'une exécution d'une autre tâche du même serveur. Les tâches existantes en conflit ne bloquent pas la reprise, mais devront être corrigées à leur prochaine modification
- [x] La comparaison croise les minutes et les heures des deux expressions, puis cherche un jour commun. Les jours sont testés champ par champ : `CronExpression::isDue()` met 2,6 s pour 366 jours quand une date n'existe jamais (30 février)

### Tâches de maintenance

- [ ] Chaque commande de maintenance reçoit `#[AsCronTask]` (schedule `default`) quand elle est portée, à l'étape 4 ou 5 : les 7 commandes Vanguard et la purge des jetons expirés. Liste dans [inventaire-laravel.md](inventaire-laravel.md#7-commandes-artisan). Portées à l'étape 4 : `vanguard:dispatch-summary-emails`, `vanguard:verify-connection-to-remote-servers`, `vanguard:ensure-connection-to-backup-destinations`

Écarts avec Laravel, tous couverts par des tests :

- « autre sauvegarde en cours sur le même serveur » : Laravel cherchait une autre tâche au statut `running`. Le port prend un verrou par serveur. Une tâche restée `running` après l'arrêt brutal d'un worker ne bloque donc plus son serveur pendant 35 minutes
- le planning lit la minute prévue, pas l'heure de traitement : une minute traitée en retard lance quand même ses tâches
- mode hebdomadaire : jour fixe au lieu de « une fois par semaine calendaire, à la première heure qui convient »
- contrainte d'heure unique étendue au cron personnalisé (décision du 2026-12-16)

### Tests

- [x] Unitaires : expressions cron de chaque mode, échéance en UTC, prochaine exécution, conflits (pas, plages, listes, jour du mois ou de la semaine, 29 et 30 février), schedule `backups`
- [x] Intégration : choix des tâches dues et envoi sur `backups`, minute en retard, remise à zéro des tâches bloquées, conditions et verrous du lancement, passage par le transport, contrainte d'heure unique, jour fixe à la création et à la reprise

**Terminé quand :** en local, chaque tâche part à l'heure prévue, une modification faite dans Symfony est prise en compte à la minute suivante, et deux exécutions de la même tâche ne se chevauchent jamais. Atteint le 2026-12-16 par les tests. La vérification avec les workers lancés pendant plusieurs jours est faite au jalon 1 (étape 4).

---

## 4. Notifications, logs en direct et workers : 6 à 8 j

### Mails

- [x] Liés aux sauvegardes : `BackupTaskFailed` (au propriétaire de la tâche, à chaque échec) et `BackupTasks/OutputMail` (flux de type e-mail), construits par `App\Mail\EmailFactory` et envoyés par `App\Notification\BackupTaskNotifier` à la fin de `BackupRunnerService::run()`
- [x] `BackupConnectionFailure` : **non porté**. Laravel ne l'envoie nulle part (classe et vue sans appel)
- [x] Récapitulatif hebdomadaire : `User/SummaryBackupMail`, envoyé par `vanguard:dispatch-summary-emails` (`#[AsCronTask('0 7 * * 1')]`) pour la semaine passée, du lundi au vendredi
- [x] Serveurs distants : `RemoteServers/SuccessfullyRemovedKey`, `RemoteServers/FailedToRemoveKey`, envoyés par le handler de `RemoveRemoteServer` (transport `async`), qui retire la clé puis supprime le serveur. L'interface (étape 7) marque le serveur pour suppression et envoie ce message
- [x] Templates Twig repris des vues Blade, même rendu : mise en page et thème CSS de `resources/views/vendor/mail` (`templates/email/layout.html.twig`, `theme.css`), CSS mis en ligne par `inline_css` (`twig/cssinliner-extra`) comme le fait Laravel. Expéditeur : `MAILER_FROM`. Laravel envoyait les mails en anglais ; depuis le 2026-12-18, ils partent dans la langue du destinataire (voir l'étape 7)

### Flux de notification (Notifier)

- [x] Discord, Microsoft Teams, Pushover, Telegram : bridge officiel de chacun (`App\Notification\NotificationStreamSender`). Le transport est construit pour chaque flux, avec l'URL ou le jeton du flux. Telegram : bot de `TELEGRAM_BOT_TOKEN`
- [x] Slack : le bridge officiel n'appelle que `chat.postMessage` avec le jeton d'un bot, et les flux Laravel enregistrent l'URL d'un webhook entrant. Petit transport Notifier `App\Notification\SlackWebhookTransport`, qui envoie le même contenu que Laravel
- [x] Lecture de la configuration des `NotificationStream` (webhook, jeton, chat) et des préférences de chaque flux (succès et/ou échec). Un message `SendBackupTaskNotification` par flux, sur le transport `async` ; les flux de type e-mail passent directement par Mailer
- [x] Respect du **quiet mode** de l'utilisateur (`quiet_until` renseigné, comme `User::hasQuietMode()`)

Écarts avec Laravel, tous couverts par des tests :

- suppression d'un serveur : Laravel supprimait le serveur deux minutes après avoir lancé le retrait de la clé, dans un autre job. Le port le supprime juste après le retrait de la clé, dans le même message
- `FailedToRemoveKey` contient le message d'erreur. Laravel ne le transmettait jamais au mail (panneau vide)
- un mail ou une notification en échec est rejoué 3 fois (après 30 s, 2 min, 8 min). Laravel ne faisait qu'un essai (`tries: 1` dans Horizon)
- `OutputMail` : le titre « # Backup Task Notification ## Task Label: » s'affichait tel quel (deux titres Markdown sur une ligne). Il devient un titre et un sous-titre
- Teams : couleur `#00FF00` au lieu de `00FF00` (format exigé par le bridge, accepté par Teams)
- `SummaryBackupMail` : le message « Perfect score » ne s'affichait jamais (comparaison d'un nombre décimal avec `=== 100`). Le port garde ce comportement

### Logs en direct : Mercure (remplace Reverb)

- [x] Publication du journal à chaque ligne pendant la sauvegarde (`/backup-tasks/{id}/log`), du statut de la tâche (`/backup-tasks/{id}`) et de la création d'un journal (`/backup-tasks/{id}/logs`) par `App\Service\Mercure\LiveUpdateService`. Mêmes données que les événements Laravel (`logOutput`, `status`, `logId`). Une publication qui échoue est journalisée et n'arrête pas la sauvegarde
- [x] Topics privés : `App\Service\Mercure\SubscriberToken` donne un jeton d'abonnement (ou une autorisation pour `Authorization::setCookie()`) limité aux tâches, serveurs et destinations de l'utilisateur. Vérifié sur le hub local : un abonné ne reçoit pas les tâches absentes de son jeton. Les pages l'utiliseront à l'étape 7
- [x] Remplace les événements `StreamBackupTaskLogEvent`, `CreatedBackupTaskLog`, `BackupTaskStatusChanged` et les canaux de `routes/channels.php`. `RemoteServerConnectivityStatusChanged` et `BackupDestinationConnectionCheck` ont leur méthode, appelée par les contrôles de connexion
- [x] En test, le hub publie par un `MockHttpClient` (`config/packages/mercure.yaml`) : la CI n'a pas de hub

Écart avec Laravel, couvert par les tests : Laravel n'enregistrait et ne diffusait le journal qu'au début et à la fin de la sauvegarde. Le moteur le signale maintenant à chaque ligne (`BackupObserver::onOutput()`), ce qui prolonge aussi les verrous de l'étape 3 à chaque ligne.

### Contrôles de connexion

- [x] `App\BackupEngine\ConnectionChecker` (dans le moteur) : connexion SSH à un serveur ; liste des buckets d'une destination S3 ; écriture puis suppression d'un fichier dans le dossier d'une destination SFTP. Mêmes contrôles que `CheckRemoteServerConnection`, `CheckS3Connection` et `CheckSftpConnection`
- [x] `App\Service\Connection\ConnectionCheckService` enregistre le statut (`online`/`offline`, `reachable`/`unreachable`) et le diffuse sur Mercure. Une destination locale n'est pas contrôlée, comme dans Laravel
- [x] `vanguard:verify-connection-to-remote-servers` et `vanguard:ensure-connection-to-backup-destinations` : toutes les six heures (`#[AsCronTask('0 */6 * * *')]`), un message par serveur ou par destination sur le transport `async`
- [x] `vanguard:validate-s3-connection {id}` : contrôle immédiat d'une destination S3. Code de sortie 1 en cas d'échec (Laravel rendait toujours 0)

### Workers : Messenger (remplace Horizon)

| Transport                         | Contenu                                                          | Workers |
| --------------------------------- | ---------------------------------------------------------------- | ------- |
| `scheduler_backups`               | choix des sauvegardes de chaque minute (`RunDueBackupTasks`)     | **1** (verrouillé) |
| `scheduler_default`               | tâches de maintenance                                            | **1** (verrouillé) |
| `backups`                         | `RunBackupTask`                                                  | N (sauvegardes en parallèle) |
| `async`                           | mails, notifications, contrôles de connexion, suppression de clés SSH | 1 ou 2  |
| `failed`                          | transport d'échec (Doctrine), consulté avec `messenger:failed:show` / `retry` | —       |

- [x] Configuration `messenger.yaml` : transports Redis (`vanguard_async`, `vanguard_backups`, base Redis dédiée en production), routing, `retry_strategy` par transport (aucun nouvel essai pour `backups`, 3 pour `async`), transport d'échec Doctrine
- [x] Options des workers : `--time-limit`, `--memory-limit`, arrêt propre au déploiement (`messenger:stop-workers`). Unités systemd et commandes locales dans [workers.md](workers.md). Pas de `--limit=1` sur `backups` : chaque worker garde la clé SSH déchiffrée
- [x] Suivi (remplace le tableau de bord Horizon) : `messenger:stats`, `messenger:failed:show`, `debug:scheduler`. La page d'administration « Files d'attente » est reportée à l'étape 7, si elle est utile
- [x] Alerte si un message part dans le transport d'échec (`App\EventListener\FailedMessageListener`, journal critique, donc Sentry), et si une tâche n'a pas eu de sauvegarde réussie depuis sa dernière exécution prévue (`app:backup:check-overdue`, chaque heure, journal en erreur)

Les commandes de maintenance liées aux comptes sont portées à l'étape 5.

### Jalon 1 : sauvegardes planifiées de bout en bout, en local

- [ ] Sur une copie fraîche : migrations, `app:import-from-laravel`, démarrage de tous les workers et de Mercure
- [ ] Pendant au moins une semaine en local, vers des serveurs et destinations de test : chaque tâche s'exécute une fois et une seule, les notifications arrivent, les logs sont écrits, les sauvegardes sont restaurables

**Terminé quand :** le jalon 1 est validé.

---

## 5. Sécurité et comptes : 6 à 10 j

- [x] Connexion par formulaire (`form_login`). Les hachés bcrypt de Laravel sont acceptés (`password_hashers: auto`). 5 essais par minute pour une adresse et une IP (`login_throttling`). Date et IP de la dernière connexion enregistrées (`App\Security\LoginListener`)
- [x] « Se souvenir de moi » (`remember_me`), inscription (`USER_REGISTRATION_ENABLED`, mail de bienvenue), réinitialisation du mot de passe avec `symfonycasts/reset-password-bundle` (table `reset_password_requests`, lien valable 60 minutes, une demande par minute). Écart : la page ne dit plus si l'adresse a un compte
- [x] 2FA avec `scheb/2fa-bundle`, sur la table de laragear sans conversion :
  - code de l'application : fournisseur maison `App\Security\TwoFactor\TotpProvider` (même calcul que laragear, vecteurs de la RFC 6238 vérifiés), un code accepté ne sert qu'une fois (verrou Redis jusqu'à son expiration)
  - codes de secours dans le même champ (`RecoveryCodeManager`), consommés sous verrou de ligne
  - appareil de confiance de scheb (cookie de 30 jours) avec les règles de `EnforceTwoFactor` : code redemandé si l'IP change de réseau (deux premiers octets) ou si le dernier code a plus de 60 jours
  - 5 codes faux par minute et par utilisateur (`TwoFactorThrottle`), mails et alertes quand les codes de secours s'épuisent
  - le code est aussi demandé après une reconnexion par « Se souvenir de moi »
  - écarts : le code est demandé à la connexion, pas à chaque requête comme le faisait `EnforceTwoFactor`. Les cookies `two_factor_verified` de Laravel ne sont pas repris : chaque utilisateur ressaisit un code après la bascule (revalidation acceptée). `APP_SECRET` doit faire 32 caractères au moins, car il signe le cookie d'appareil de confiance
- [x] Mails 2FA : `EnabledMail`, `DisabledMail`, `AdminDisabledTwoFactorMail`, `BackupCodeConsumedMail`, `LowBackupCodesNoticeMail`, `NoBackupCodesRemainingNoticeMail`, `RegeneratedBackupCodesMail`, `ViewedBackupCodesMail`, `LongstandingTwoFactorFollowUpMail` (méthodes de `App\Mail\EmailFactory`). Activation, désactivation, consultation et régénération des codes se font depuis le profil : ces quatre mails partent à l'étape 7
- [x] OAuth avec `knpuniversity/oauth2-client-bundle` : GitHub, GitLab, Bitbucket, liés par `UserConnection`, avec les scopes de Socialite. Mêmes URL de rappel que Laravel (`/auth/{github,gitlab,bitbucket}/callback`) : rien à redéclarer chez les fournisseurs si le domaine ne change pas. Écart : un compte déjà lié à un autre utilisateur n'est plus lié au compte connecté, et ne le connecte plus à la place. Un profil sans adresse est refusé avec le message d'erreur générique (Laravel échouait aussi, à l'insertion)
- [x] État du compte : `App\Security\UserChecker` refuse un compte suspendu à la connexion, et à chaque requête (`user_checker_on_refresh`)
- [x] Commandes de compte, mêmes noms et mêmes messages que Laravel :
  - `vanguard:disable-two-factor {email}` et `vanguard:disable-user-account {user}`. La suspension ne supprime plus les sessions : le contrôle à chaque requête déconnecte l'utilisateur
  - planifiées : `vanguard:unsuspend-users` (3 h, message `LiftSuspension` traité par le worker), `vanguard:reset-quiet-mode` (minuit), `vanguard:notify-old-backup-codes` (le 1er du mois), `vanguard:tokens-expiring-soon` (9 h), `vanguard:prune-expired-tokens` (5 h, remplace `sanctum:prune-expired`)
  - `vanguard:version [--check]`, avec le fichier `VERSION` repris de Laravel
  - écart : une commande qui échoue rend le code de sortie 1 (Laravel rendait 0)
- [x] Voters : `App\Security\OwnerVoter` reprend les 6 policies (`view`, `update`, `forceDelete`, et `delete` pour les destinations) avec les raisons de refus de Laravel. `App\Security\AdminVoter` donne `ROLE_ADMIN` aux adresses de `ADMIN_EMAIL_ADDRESSES`
- [x] Langue de l'utilisateur (`App\EventListener\UserLanguageListener`, langues du paramètre `app.available_languages`). Les traductions de `lang/de.json` sont reprises au format ICU dans `translations/messages+intl-icu.de.yaml` ; le danois est retiré (étape 7). Laravel ne réglait pas le fuseau par requête : `users.timezone` sert à l'affichage des dates, à l'étape 7
- [x] Journal d'audit : fait à l'étape 1
- [ ] Sessions actives : la page du profil (liste et déconnexion des autres appareils) est reportée à l'étape 7, avec le stockage des sessions dans Redis
- [x] Autres mails de compte : `WelcomeMail`, `DeletionConfirmationMail`, `DeviceAuthenticationLogIn`, `SuspensionLiftedMail`, `QuietModeExpiredMail`, `PersonalAccessTokenExpiringSoonMail`. `DeletionConfirmationMail` part à l'étape 7 (suppression du compte), `DeviceAuthenticationLogIn` à l'étape 6 (connexion de l'application mobile)

**Terminé quand :** un utilisateur de la copie de production se connecte en local avec son mot de passe et sa 2FA actuels, et les tests de sécurité réécrits passent.

---

## 6. API Platform : 6 à 9 j

- [x] Ressources (`src/Api/Resource`), lues et écrites par des providers et processors (`src/Api/State`), sans l'intégration Doctrine d'API Platform : `BackupTask`, `BackupDestination`, `RemoteServer`, `NotificationStream`, `Tag`, `BackupTaskLog`, `User` (utilisateur courant)
- [x] Opérations métier : `backup-tasks/upcoming`, `{id}/status`, `{id}/latest-log`, `{id}/run` (mêmes contrôles et mêmes codes 404, 403, 409 et 429 que `RunBackupTaskController`), `ssh-key`
- [x] Authentification : pare-feu `api` avec `access_token` et `App\Security\Api\SanctumTokenHandler`, qui lit `personal_access_tokens` (SHA-256) : **les jetons existants restent valables**, avec ou sans leur identifiant `id|`. La date d'expiration et `last_used_at` sont gérées comme Sanctum. Les abilities deviennent des scopes, vérifiés par `access_control` avec le voter `OAUTH2_SCOPE` de Symfony, avant la recherche de l'objet comme le middleware `ability` (même message 403). `POST sanctum/token` garde son chemin, son réglage `ENABLE_DEVICE_AUTH_ENDPOINT` et le mail `DeviceAuthenticationLogIn`
- [x] Limites de débit par utilisateur (`App\Api\EventListener\ApiRateLimitListener`, limiteurs de `rate_limiter.yaml`) : 60 requêtes par minute, 30 écritures, 20 lectures du statut d'une tâche, 5 lancements de tâche. En-têtes `X-RateLimit-*` et `Retry-After` de Laravel
- [x] Suivi d'usage dans `api_usages` (`ApiUsageListener`) : routes connues et utilisateur authentifié, comme `TrackAPIUsage`
- [x] **Format JSON actuel conservé** (décision de l'étape 0) :
  - [x] Format `json` seul, JSON-LD / Hydra désactivés (la documentation reste sur `/api/docs`)
  - [x] Classes de sortie (DTO) qui reproduisent les champs des `*Resource` Laravel, dates au format de Carbon (`2026-03-14T08:05:00.000000Z`), ou brutes pour les colonnes sans cast
  - [x] Enveloppe `{"data": {...}}` pour un élément (`ResourceEnvelopeNormalizer`)
  - [x] Collections paginées au format Laravel : `{"data": [...], "links": {...}, "meta": {...}}`, avec les liens de pages de `UrlWindow` (`App\Api\Pagination\Paginator`)
  - [x] Paramètres de pagination `page` et `per_page`
  - [x] Erreurs : 404 et 403 au format de chaque contrôleur (`{"message": ...}`, parfois avec `error`), 401 `Unauthenticated.`, et 422 au format Laravel, dans les trois variantes des contrôleurs (`ValidationErrorFormat`)
- [ ] Tests de compatibilité : les tests Pest de l'API sont portés dans `tests/Api` (143 tests), avec les corps de réponse lus dans le code Laravel. Reste à comparer les réponses des deux applications sur la même copie de base, avec Laravel lancé depuis `laravel-legacy/` : à faire pendant la recette de l'étape 8, car lancer Laravel écrit dans le worktree (`storage/`, `vendor/`)
- [x] Mails : `PersonalAccessTokenExpiringSoonMail` (fait à l'étape 5)

Écarts voulus avec Laravel :

- un compte suspendu ne peut plus utiliser l'API (401), comme sur le site ;
- le jeton est lu dans l'en-tête `Authorization` seulement. Les préfixes de jeton de Sanctum (`SANCTUM_TOKEN_PREFIX`) ne sont pas gérés : Vanguard n'en définit pas ;
- les types JSON sont stricts : une chaîne à la place d'un entier donne une erreur 422 sur le champ. Les préférences de notification acceptent les formes de la règle `boolean` (`true`, `1`, `"1"`...) ;
- les messages de validation sont ceux de Symfony, sauf ceux que les clients lisent (`The selected remote server is invalid.`, `The ip address has already been taken.`, `The provided credentials are incorrect.`, couleur d'étiquette) ;
- `connection.port` d'un serveur est un entier (Laravel rendait une chaîne en lecture) ;
- `notification_streams_count` compte les flux de la tâche, et `storage.appended_filename` donne le suffixe : Laravel rendait toujours 0 et null ;
- `backup-tasks/upcoming` ne liste plus que les tâches de l'utilisateur (Laravel listait celles de tous les utilisateurs) ;
- `logs.today` de `/api/user` compte les journaux du jour dans le fuseau de l'utilisateur ;
- les paliers de limite ont chacun leur compteur. Laravel comptait les deux paliers d'une route sur la même clé : une écriture comptait deux fois, et la limite réelle était de 15 écritures et 30 lectures par minute. Une réponse 429 est enregistrée dans `api_usages` ;
- `POST sanctum/token` est limité à 5 essais par minute pour une adresse et une IP, comme le formulaire de connexion.

**Terminé quand :** jalon 2, toutes les routes répondent comme Laravel sur la même copie de base, avec les jetons existants.

---

## 7. Interface : 20 à 28 j ✅ (2026-12-18)

Ordre conseillé : les écrans les plus utilisés d'abord. Pour chaque écran : rendu, actions, validations, droits, et tests repris de la matrice de parité.

- [x] **Layout** : navigation, fil d'Ariane, messages flash (remplace Toaster), sélecteur de langue (champ du profil, seul endroit où Laravel le propose ; anglais, français, italien et allemand, voir les écarts), thème, pages d'erreur (`templates/bundles/TwigBundle/Exception/error.html.twig`, aperçu sur `/_error/{code}` en dev)
- [x] **Tableau de bord** : tâches à venir, graphiques Chart.js
- [x] **Tâches de sauvegarde** (17 composants) : liste et filtres, création, modification (cron, jour hebdomadaire), copie, suppression, lancement, pause, logs en direct (Mercure), historique
  - [x] Webhook `POST /webhooks/backup-tasks/{id}/run` (`TriggerRunWebhookController`) : pare-feu `webhooks` sans sécurité ni CSRF, 10 appels par minute et par tâche, 404 JSON `Record not found.`
- [x] **Serveurs distants** (6) : CRUD, clé SSH, test de connexion, tunnel, accès base
- [x] **Destinations** (7) : CRUD, S3 et SFTP, test de connexion
- [x] **Flux de notification** (7) : CRUD, envoi de test
- [x] **Scripts** (8) : CRUD, rattachement aux tâches
- [x] **Tags** (5) : CRUD
- [x] **Profil** (8) : compte, mot de passe et suppression du compte, 2FA, jetons d'API, connexions OAuth, sessions, journal d'audit, mode silencieux, aide, « Year in review » (`ProfileController`, composants `Profile:*`, `TwoFactorService`, `ApiTokenService`, `OAuthAccounts`, `AuditLogService`, `QuietModeService`, `YearInReviewService`). `PendingPagesController` est supprimé : toutes les pages sont portées
- [x] **Administration** (7) : utilisateurs, suspensions, vérificateur d'IP, détails de l'instance (sans l'indicateur Pulse) : `AdminController`, composants `Admin:UserRow` et `Admin:IpChecker`, `InstanceService`
- [x] **Divers** : génération des clés SSH (`GenerateSshKeysButton`, bandeau des clés manquantes)
- [x] **Page Statistiques** (`StatisticsPage`, graphiques Chart.js) : `StatisticsController`, `StatisticsService`
- Non portés : Spotlight, Pulse (lien du menu admin), page Experiments. Bandeau des nouveautés reporté

Écarts voulus avec Laravel :

- le taux de réussite et les tâches à venir du tableau de bord ne comptent que les tâches de l'utilisateur. L'étape 3 de « Get started » vérifie les tâches ;
- les listes de choix (serveurs, destinations, tâches d'un script, tâche à copier) ne proposent que les objets de l'utilisateur, et le serveur doit avoir un mot de passe de base pour une tâche de base de données ;
- les messages de succès du formulaire de script ne sont plus inversés. Telegram n'est proposé que si `TELEGRAM_BOT_ID` est défini ;
- un serveur sans tunnel enregistre le port 22, pas null ;
- la fréquence n'est demandée que sans expression cron. La règle Laravel la demandait toujours, ce que contredit le test Laravel « custom cron expression » : à vérifier pendant la recette ;
- dans le formulaire de tâche, l'interrupteur « cron personnalisé » décide (Laravel regardait si une expression était saisie). Le jour de la semaine se choisit dans le formulaire et passe en UTC avec l'heure. Le mot de passe de chiffrement n'est plus affiché en modification, et un champ vide le garde. La navigation au clavier entre les étapes n'est pas portée ;
- la copie d'une tâche convertit l'heure saisie depuis le fuseau de l'utilisateur, donne à la copie son propre jeton de webhook et la fait partir prête, sans exécution (Laravel copiait le jeton, le statut et les dates d'exécution) ;
- le journal d'une tâche en cours arrive par Mercure seulement, sans l'interrogation toutes les 5 secondes de Livewire. La sortie d'un script s'ouvre sous le script, pas dans une deuxième fenêtre ;
- supprimer un journal redessine l'historique au lieu de recharger la page ;
- les pages d'erreur utilisent les styles et le JavaScript de l'application, pas Tailwind et Alpine chargés depuis un CDN. La page 403 affiche toujours son message, et non le message de l'exception : celui de Symfony (« Access Denied. ») n'est pas destiné à l'utilisateur. La page 419 est gardée, mais Symfony ne renvoie pas ce code : un jeton CSRF expiré donne une erreur de formulaire. Le lien de la page 503 vient de `STATUS_PAGE_URL`, et n'apparaît pas quand la variable est vide, comme dans Laravel ;
- la page Statistiques ne compte que les données de l'utilisateur (Laravel comptait celles de tous les utilisateurs pour les volumes, les graphiques de sauvegardes, de tailles et de durées). Le graphique des 90 jours compte les sauvegardes faites, par type de tâche : Laravel comptait les tâches créées, et toutes comme des bases. Les tailles moyennes sont des nombres en Mo, que Chart.js peut dessiner, et la durée moyenne d'un jour ne mélange plus les sauvegardes et les journaux de la tâche. ;
- dans le profil, un fuseau, une langue, une destination ou un nombre d'éléments par page hors de la liste reçoit un seul message par champ (Laravel distinguait « min », « max » et « in » pour la pagination). Le changement de mot de passe affiche un toast « Password updated. » (Laravel n'affichait rien). La suppression du compte envoie le mail, déconnecte l'utilisateur et renvoie vers `/`, comme Laravel ; les jetons d'API du compte restent en base, comme dans Laravel (ils n'ont pas de clé étrangère).
- le QR code de la 2FA est dessiné dans le navigateur à partir de l'URI `otpauth://` (bibliothèque JavaScript `uqr` dans l'importmap), au lieu du SVG de laragear. Les codes de secours se téléchargent par la route `/profile/mfa/backup-codes`. La désactivation garde le cookie d'appareil de confiance de scheb, qui ne sert plus sans 2FA.
- dans les jetons d'API, la fenêtre de révocation affiche le jeton choisi (Laravel affichait le dernier jeton de la liste, la variable de la boucle). L'expiration courte (« 3d 2h from now ») reste en anglais, comme les autres durées relatives du portage.
- dans les connexions OAuth, un appel en erreur à l'API du fournisseur est écrit dans le journal, sans toast (Laravel affichait un toast pendant le rendu). Le rafraîchissement du jeton passe par league/oauth2-client, comme la connexion.
- la page des sessions ne liste pas les sessions : Symfony garde les sessions dans des fichiers PHP, sans lien avec l'utilisateur, et la table `sessions` de Laravel n'est pas reprise. La page affiche un avertissement, comme Laravel avec un pilote de session autre que « database ». « Terminate Other Sessions » reste disponible : le mot de passe est haché à nouveau, et Symfony déconnecte les sessions qui gardent l'ancien hachage (logoutOtherDevices() de Laravel). Lister les sessions demanderait un gestionnaire de sessions en base qui note l'utilisateur, l'adresse IP et le navigateur.
- la page des détails de l'instance remplace « Laravel Components » par « Symfony Components » : version de Symfony et workers Messenger, repérés par le processus `messenger:consume` comme Laravel repérait Horizon. Pas d'indicateur Pulse. La configuration SMTP montre l'hôte, le port et le schéma de `MAILER_DSN`, au lieu de l'hôte, du port et du chiffrement. ;
- le vérificateur d'IP garde ses résultats jusqu'à la recherche suivante, même si l'adresse ou le type change entre-temps. L'URL ne suit pas la recherche : une adresse dans l'URL (`/admin/ip-checker/{ip}`) lance toujours la recherche au chargement. Les durées (« 5 days ago ») sont en anglais, sans les traductions de Carbon ;
- dans la liste des utilisateurs, chaque ligne porte ses trois modales (suspension, levée, historique) et se redessine seule après une action, au lieu de recharger toute la table. La suspension ne supprime pas les sessions (voir l'étape 5). Une date de fin invalide est refusée avec « This value is not a valid date. » ;
- le journal d'audit s'exporte par un lien vers `/profile/audit-logs/export`, avec la recherche en cours, sans le toast « Downloading your audit logs.. ». Les dates de l'export et du filtre `created:` restent celles de Laravel : fuseau de l'utilisateur pour l'export, UTC pour le filtre. ;
- le bilan de l'année garde ses chiffres en cache sous une clé qui porte l'année (Laravel montrait le bilan de l'année précédente l'année suivante), et le volume sauvegardé ne compte que les sauvegardes de l'utilisateur. L'écran d'attente s'affiche pendant le calcul par `data-loading` ;
- le menu utilisateur a une entrée « Preferences », sous « Security Settings », qui mène à la gestion des scripts (demande du 2026-12-18, absente de Laravel) ;
- langues (demande du 2026-12-18) : le profil propose l'anglais, le français, l'italien et l'allemand. Le danois est retiré : la migration `Version20261218090000` passe ses utilisateurs en anglais. Les traductions sont au format ICU MessageFormat (`translations/messages+intl-icu.{en,fr,it,de}.yaml`), le texte anglais reste la clé, et les paramètres sont nommés sans `:` (`{label}`, `{count, plural, …}`). Le fichier anglais contient toutes les clés : sans lui, le traducteur ne formaterait pas une clé ICU absente. Les messages flash construits en PHP avec un paramètre sont des `TranslatableMessage`, traduits à l'affichage ;
- une case du profil, « Use this language for the application interface », décide de la langue de l'interface : cochée, l'interface et les dates suivent la langue choisie ; décochée, elles restent en anglais. La colonne `users.language_for_interface` (vraie par défaut) est propre à Symfony, Laravel l'ignore. Les pages invitées (connexion, inscription, mot de passe oublié) restent en anglais ;
- les mails partent dans la langue du destinataire, quelle que soit la case, et en anglais si sa langue n'est pas proposée. `EmailFactory` devient un service : il traduit le sujet et fixe la locale du mail (`TemplatedEmail::locale()`), que le rendu du template applique avec `LocaleSwitcher`, y compris dans un worker Messenger. Les mails d'un flux de notification de type e-mail suivent la langue du propriétaire de la tâche. Les dates du récapitulatif hebdomadaire et du mail d'expiration d'un jeton suivent la langue du mail (`IntlDateFormatter`), et gardent le format de Laravel en anglais. Les messages des autres flux (Slack, Discord, Teams, Telegram, Pushover) suivent aussi la langue du propriétaire de la tâche, et gardent le texte de Laravel en anglais.

**Terminé quand :** jalon 3, toutes les lignes de la matrice de parité sont couvertes.

Bilan au 2026-12-18 : toutes les lignes de la matrice sont couvertes, sauf le bandeau des nouveautés, reporté après la migration. Passage dans un navigateur (Brave sans interface) sur la base de développement : connexion, graphiques de la page Statistiques, erreurs de validation renvoyées par un composant Live (affichées sous chaque champ après la réponse 422), modales du journal et de la copie d'une tâche, QR code de la 2FA. Aucune erreur JavaScript. La modale du journal d'audit n'a pas été ouverte, faute d'entrée dans le journal du compte de développement.

---

## 8. Recette longue, répétition et bascule : 5 à 8 j

### Recette longue, en local

- [ ] Matrice de parité entièrement cochée
- [ ] Copie de la production chargée par `sh bin/refresh-local-db <dump>`, avec l'`APP_KEY` de la production dans `.env.local` : `app:import-from-laravel` passe sans erreur (vérification des secrets comprise)
- [ ] Recette complète sur une copie fraîche : chaque écran, chaque type de sauvegarde, chaque destination, chaque canal de notification, la 2FA, l'OAuth, l'API
- [ ] Fonctionnement continu pendant la durée choisie (plusieurs semaines), avec les workers et Mercure, sans erreur inexpliquée
- [ ] [Évolutions Laravel à reporter](#évolutions-laravel-à-reporter) : tout est reporté

### Préparation du VPS (sans rien changer pour Laravel)

- [ ] PHP 8.4 ou plus en FPM, avec les extensions nécessaires (vérifier que Laravel, encore en production, le supporte, ou installer un pool FPM séparé)
- [ ] Nouveau répertoire, par exemple `/var/www/vanguard-symfony`, avec `.env.local` de production (secrets, `APP_KEY` Laravel pour la reprise, DSN Redis, Mercure, Mailer, `ADMIN_EMAIL_ADDRESSES`, identifiants OAuth `GITHUB_*`, `GITLAB_*`, `BITBUCKET_*`). `APP_SECRET` fait 32 caractères au moins
- [ ] Mercure : hub en service (binaire Mercure ou Caddy), nginx relaie `/.well-known/mercure`
- [ ] Services des workers (systemd ou Supervisor) : un par ligne du tableau de l'étape 4, **créés mais désactivés**
- [ ] Vhost nginx Symfony écrit, **non activé**
- [ ] URL de callback OAuth vérifiées chez GitHub, GitLab et Bitbucket
- [ ] Clés SSH de Vanguard (`storage/app/ssh*` côté Laravel) copiées dans le nouveau répertoire, avec leur passphrase : sans elles, plus aucun serveur distant n'est joignable

### Répétition générale sur le VPS

- [ ] Copie de la base de production dans une base temporaire (par exemple `vanguard_rehearsal`)
- [ ] Symfony pointé sur cette base, servi sur un nom d'hôte ou un port de test, **workers de sauvegarde et notifications désactivés** (pour ne pas lancer de sauvegardes en double avec Laravel)
- [ ] Déroulé complet du jour J, chronométré : migrations, `app:import-from-laravel`, tests rapides
- [ ] Retour arrière testé
- [ ] Suppression de la base temporaire

### Jour J : bascule

- [ ] Annonce aux utilisateurs (créneau, appareils de confiance 2FA peut-être à revalider)
- [ ] Côté Laravel : `php artisan down`, arrêt du cron du scheduler, de Horizon et de Reverb
- [ ] Dump complet de la base (`pg_dump -Fc`), `APP_KEY` Laravel mise en lieu sûr
- [ ] `doctrine:migrations:migrate`, puis `app:import-from-laravel`
- [ ] Démarrage de Mercure et des workers Symfony
- [ ] nginx : activation du vhost Symfony, **désactivation du lien vers le code Laravel**, `nginx -t` puis rechargement
- [ ] Tests rapides : connexion, 2FA, tableau de bord, logs en direct, lancement manuel d'une sauvegarde, API avec un jeton existant
- [ ] Lancer à la main les sauvegardes dont l'échéance est tombée pendant la coupure

### Retour arrière (préparé et testé pendant la répétition)

1. Arrêter les workers Symfony et Mercure
2. Restaurer le dump pris au jour J
3. nginx : réactiver le lien vers le code Laravel
4. Côté Laravel : redémarrer Horizon, Reverb et le cron du scheduler, puis `php artisan up`

### Après la bascule

- [ ] Surveillance renforcée pendant deux semaines (transport d'échec, logs, sauvegardes réussies par tâche)
- [ ] Migration de nettoyage, une fois le retour arrière exclu : suppression des tables propres à Laravel (`jobs`, `failed_jobs`, `job_batches`, `cache`, `cache_locks`, `sessions`, `password_reset_tokens`, `migrations`, `pulse_*`, `features`) et retrait de leur nom du `schema_filter` de Doctrine
- [ ] Après la période de surveillance : arrêt définitif des services Laravel (Horizon, Reverb), archivage puis suppression du répertoire Laravel sur le VPS
- [ ] Suppression du worktree local `laravel-legacy/` (`git worktree remove laravel-legacy`)
- [ ] Mise à jour du `README` et de la documentation (`docs/`), dont [restore-postgresql-dump.md](restore-postgresql-dump.md) si des chemins ou des noms ont changé

**Terminé quand :** jalon 4, Symfony tourne seul en production depuis deux semaines.

---

## Après la migration

- [ ] Bandeau des nouveautés : commande `FetchNewFeatures` (lecture de `new_features.json`), cache, bandeau masquable par utilisateur (`UserDismissal`). ~1 j

---

## Évolutions Laravel à reporter

Laravel continue d'évoluer en production pendant le chantier. Noter ici chaque correctif ou migration, pour le reporter dans Symfony avant la bascule :

| Date | Commit Laravel | Type (correctif, migration, fonction) | Sujet | Reporté dans Symfony |
| ---- | -------------- | ------------------------------------- | ----- | -------------------- |
|      |                |                                       |       |                      |
