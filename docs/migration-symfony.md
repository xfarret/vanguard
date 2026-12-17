# Migration de Vanguard vers Symfony 8 et API Platform : étude

> **Statut :** étude uniquement, non réalisée.
> **Date :** 2026-12-16. Version de Vanguard étudiée : `1.13.2`, en Laravel 13 (branche `upgrade13`).
> Les versions de paquets citées évoluent : les revérifier avant de lancer le chantier.
> Plan d'action détaillé : [migration-symfony-todo.md](migration-symfony-todo.md).

## Synthèse

|                         |                                                                                                                                                                                         |
| ----------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Objectif**            | Aligner Vanguard sur la stack de l'équipe (Symfony) et utiliser les composants Symfony, dont Scheduler et Messenger pour la planification et les workers.                                     |
| **Faisable ?**          | Oui, mais c'est une **réécriture**, pas une conversion : Livewire, Blade et Eloquent n'ont pas d'équivalent direct.                                                                       |
| **Approche**            | Nouveau projet Symfony 8 (branche `symfony`) sur **le même schéma PostgreSQL**, développé et testé en local sur une copie de la production. **Bascule unique**, sans cohabitation : Laravel tourne seul jusque-là. |
| **Effort estimé**       | **~62 à 94 jours-homme**, soit 3 à 5 mois pour une personne. L'interface en représente environ 30 %.                                                                                    |
| **Ce qui se réutilise** | La logique du moteur de sauvegarde (Flysystem, phpseclib, AWS SDK et les commandes `pg_dump`/`openssl` restent les mêmes), le schéma de base, les données.                               |
| **Gain principal**      | La planification passe à Symfony Scheduler : minutes manquées rattrapées, verrous, plus de tâche bloquée en « running ».                                                                  |
| **Risques principaux**  | Volume de l'interface (72 composants Livewire), reprise des secrets chiffrés avec la clé Laravel (`APP_KEY`), parité fonctionnelle sans suite de tests réutilisable.                    |
| **Conséquence**         | Fin du suivi du projet Vanguard d'origine : ses évolutions ne pourront plus être récupérées.                                                                                             |

## État de départ

### Volume

| Élément                         | Quantité                                                                                            |
| ------------------------------- | --------------------------------------------------------------------------------------------------- |
| Code PHP dans `app/`            | ~25 000 lignes                                                                                      |
| Modèles Eloquent                | 19 (dont ~8 vraiment métier)                                                                        |
| Migrations                      | 76                                                                                                  |
| Composants Livewire             | 72 (17 sur les tâches de sauvegarde, 9 sur le profil, 8 sur les scripts, 7 admin…)                  |
| Vues Blade                      | 220, dont 16 en Volt                                                                                |
| Routes web / API                | 44 / 38                                                                                             |
| Jobs en file                    | 13 (sauvegardes, contrôles de connexion, notifications Slack/Teams/Discord/Pushover/Telegram, SSH)  |
| Commandes planifiées            | 11                                                                                                  |
| Mails                           | 21 classes                                                                                          |
| Policies / middlewares          | 6 / 5                                                                                               |
| Tests Pest                      | 152 fichiers                                                                                        |
| Moteur de sauvegarde            | ~3 500 lignes (`app/Services/Backup`)                                                               |

### Dépendance du code à Laravel

| Composant Laravel              | Usages | Remarque                                                         |
| ------------------------------ | -----: | ---------------------------------------------------------------- |
| Livewire                       |    313 | Toute l'interface                                                |
| Spotlight (`wire-elements`)    |    156 | Palette de commandes                                             |
| Toaster                        |    142 | Messages flash                                                   |
| `ShouldQueue`                  |     64 | Jobs, mails et événements en file                                |
| Volt                           |     33 | Composants dans les vues                                         |
| Horizon                        |     25 | Tableau de bord des files                                        |
| Broadcasting / Reverb          |     26 | Logs de sauvegarde en direct                                     |
| Sanctum                        |     20 | Jetons d'API avec abilities                                      |
| Socialite                      |     16 | Connexion GitHub, GitLab, Bitbucket                              |
| Pulse / Pennant                |  9 / 4 | Statistiques, feature flags                                      |

Le **moteur de sauvegarde** est le code le moins lié à Laravel : il dépend surtout de phpseclib, Flysystem et du SDK AWS. Ses seuls liens avec Laravel sont la façade `Log` (7 usages), `Mail` (1) et les modèles `BackupTask`, `BackupTaskLog` et `BackupDestination`.

## Choix d'architecture

### Nouveau projet ou conversion sur place

**Nouveau projet.** Laravel et Symfony ne peuvent pas cohabiter proprement dans le même noyau. Un projet séparé permet de développer et de tester longuement sans toucher à l'application en production.

### Base de données : garder le schéma

Le projet Symfony **se branche sur la base existante** : on écrit le mapping Doctrine des tables actuelles (`#[ORM\Table(name: 'backup_tasks')]`, etc.) au lieu de recréer le schéma.

- Pas de migration de données au moment de la bascule, à part les secrets (voir plus bas).
- Les migrations Doctrine partent d'une **version de base** (`doctrine:migrations:version --add --all` sur le schéma actuel). Les 76 migrations Laravel ne sont pas portées.
- Les colonnes propres à Laravel (`remember_token`, tables `jobs`, `failed_jobs`, `cache`, `sessions`, `pulse_*`, `telescope_*`…) sont supprimées après la bascule.

### Secrets chiffrés avec la clé Laravel

Plusieurs colonnes sont chiffrées par `Crypt`, avec `APP_KEY` (AES-256-CBC + HMAC) :

| Table                 | Colonnes                                                                           |
| --------------------- | ---------------------------------------------------------------------------------- |
| `backup_destinations` | `s3_access_key`, `s3_secret_key`, `s3_bucket_name`, `custom_s3_endpoint`           |
| `backup_tasks`        | `encryption_password`                                                              |
| `remote_servers`      | `database_password`                                                                |
| two-factor (laragear) | secret TOTP, codes de récupération                                                 |

Deux options :

Comme il n'y a pas de cohabitation, une **commande de reprise** (`app:import-from-laravel`) vérifie que ces colonnes se déchiffrent avec `APP_KEY`. Symfony garde le format et la clé de Laravel (décision du 2026-12-16) : rien n'est rechiffré, et un retour arrière vers Laravel reste possible. Elle est rejouée sur chaque copie locale, puis lancée une seule fois sur la production, au moment de la bascule. Symfony n'a jamais besoin de lire le format Laravel en fonctionnement normal.

Les **fichiers de sauvegarde** ne sont pas concernés : leur chiffrement passe par `openssl` sur le serveur distant, indépendamment du framework. Les sauvegardes existantes restent restaurables (voir [restore-postgresql-dump.md](restore-postgresql-dump.md)).

Les **mots de passe** utilisateurs (bcrypt) sont lus tels quels par le `PasswordHasher` de Symfony (`auto` ou `bcrypt`), sans réinitialisation.

## Correspondance des composants

| Laravel                                     | Symfony 8                                                                         | Difficulté |
| ------------------------------------------- | --------------------------------------------------------------------------------- | :--------: |
| Eloquent (19 modèles)                       | Doctrine ORM (entités + repositories)                                             |     🔴     |
| Scopes, accesseurs, casts                   | Méthodes de repository, méthodes d'entité, types Doctrine                         |     🟠     |
| Livewire + Volt (72 composants)             | Symfony UX Live Components + Twig, ou front séparé (voir [Interface](#interface)) |     🔴     |
| Blade (220 vues)                            | Twig                                                                              |     🔴     |
| Form Requests, règles de validation         | Contraintes Validator, Form                                                       |     🟠     |
| Policies (6)                                | Voters                                                                            |     🟢     |
| Middlewares (5)                             | Event subscribers (`kernel.request`), firewall                                    |     🟢     |
| Jobs (13) + queue Redis                     | Messages + handlers Messenger                                                     |     🟢     |
| Horizon                                     | `messenger:stats` / `messenger:failed:*`                                          |     🟠     |
| Scheduler (11 commandes)                    | Symfony Scheduler (`#[AsSchedule]`, `#[AsCronTask]`)                              |     🟢     |
| Commandes Artisan (16)                      | Commandes Console                                                                 |     🟢     |
| Événements (5) + listeners                  | EventDispatcher                                                                   |     🟢     |
| Broadcasting + Reverb (logs en direct)      | Mercure (`symfony/mercure-bundle`) + Turbo Streams                                |     🟠     |
| Mails (21)                                  | Mailer + Twig (`TemplatedEmail`)                                                  |     🟢     |
| Slack, Teams, Discord, Pushover, Telegram   | **Notifier** : un bridge officiel existe pour chacun                              |     🟢     |
| Sanctum (jetons + abilities)                | API Platform + `access_token` du firewall + Voters sur les scopes                 |     🟠     |
| API (38 routes, 13 contrôleurs)             | API Platform (ressources, State Providers / Processors)                           |     🟢     |
| Socialite                                   | `knpuniversity/oauth2-client-bundle`                                              |     🟢     |
| laragear/two-factor                         | `scheb/2fa-bundle` (TOTP, codes de secours, appareils de confiance)               |     🟠     |
| Spotlight                                   | Composant maison (Live Component ou Stimulus)                                     |     🟠     |
| Toaster                                     | Flash messages + Stimulus / Turbo                                                 |     🟢     |
| Pennant (feature flags)                     | Paramètres de configuration, ou un bundle de flags si l'équipe en a un            |     🟢     |
| Pulse (statistiques)                        | Page de statistiques en requêtes Doctrine, ou outil d'observabilité de la stack   |     🟠     |
| Breadcrumbs                                 | Fonction Twig maison                                                              |     🟢     |
| Pest (152 fichiers)                         | PHPUnit (ou Pest) + `WebTestCase` / `KernelTestCase`, Foundry pour les fixtures   |     🔴     |

## Planification avec Symfony Scheduler

Décision du 2026-12-16 : l'orchestrateur générique analysé dans [orchestrateur-analyse.md](orchestrateur-analyse.md) n'est pas repris. Il aurait fallu une `CronTask` par `BackupTask`, un écouteur Doctrine pour garder les deux d'accord, et une reprise de son code et de ses corrections, pour un besoin que Symfony Scheduler couvre seul. Le planning reste dans `backup_tasks`, comme dans Laravel.

### Fonctionnement actuel

1. Chaque minute, le scheduler Laravel lance `ExecuteScheduledBackupTasksCommand`.
2. La commande charge les tâches au statut `ready` et garde celles qui doivent tourner maintenant :
   - tâche quotidienne ou hebdomadaire : `time_to_run_at` (HH:MM, en UTC) doit être égal à l'heure courante ;
   - sinon : `custom_cron_expression` doit être dû.
3. `$task->run()` passe la tâche à `running` et envoie `RunDatabaseBackupTaskJob` ou `RunFileBackupTaskJob` dans la file Redis (timeout `BACKUP_JOB_TIMEOUT`).
4. À la fin du job, la tâche repasse à `ready`. Si le worker meurt, `ResetInoperativeBackupTasksCommand` débloque la tâche.

**Limites :** une sauvegarde est perdue si le tick de la minute saute. Le mode hebdomadaire n'a pas de jour fixe (voir plus bas).

### Fonctionnement dans Symfony

```text
Schedule « backups » (statique, stateful, verrouillé)
    │ chaque minute
    ▼
RunDueBackupTasks(minute prévue) ──► RunDueBackupTasksHandler
                                      ├─ remet à « prête » les tâches bloquées
                                      └─ tâches dues à cette minute (BackupScheduleService)
                                           │ une par tâche
                                           ▼
                        RunBackupTask (transport « backups », sans nouvel essai)
                                           │
                                           ▼
                                  RunBackupTaskHandler
                                  ├─ compte suspendu, pause : abandon journalisé
                                  ├─ verrou par tâche et par serveur (Lock)
                                  └─ BackupRunnerService ──► moteur de sauvegarde
```

| Élément                         | Rôle                                                                                                                       |
| ------------------------------- | -------------------------------------------------------------------------------------------------------------------------- |
| `App\Scheduler\BackupSchedule`  | `#[AsSchedule('backups')]`, un `RecurringMessage::cron('* * * * *')` qui porte la minute prévue (`MessageContext::triggeredAt`) |
| `App\Service\Backup\BackupScheduleService` | Expression cron de chaque tâche, échéance, prochaine exécution, conflit entre deux tâches                                  |
| `RunDueBackupTasksHandler`      | Choix des tâches dues, remise à zéro des tâches bloquées                                                                   |
| `RunBackupTaskHandler`          | Conditions de lancement de Laravel, verrous, appel de `BackupRunnerService`. Utilisé aussi par `app:backup:run`              |
| `#[UniqueRunTimePerServer]`     | Contrainte « heure unique par serveur », cron personnalisé compris                                                         |

Configuration :

```yaml
# config/packages/scheduler.yaml
scheduler:
    schedules:
        backups:
            stateful: true   # minutes manquées rattrapées, un seul worker à la fois

# config/packages/messenger.yaml
messenger:
    transports:
        backups:
            dsn: '%env(BACKUPS_TRANSPORT_DSN)%'
            retry_strategy:
                max_retries: 0   # pas de nouvel essai automatique d'une sauvegarde
    routing:
        App\Message\RunBackupTask: backups
```

Workers : `messenger:consume scheduler_backups` (le verrou du schedule empêche deux workers de le traiter ensemble), et autant de `messenger:consume backups` que de sauvegardes en parallèle souhaitées.

Une modification de tâche est prise en compte à la minute suivante, sans rechargement : le handler relit `backup_tasks` à chaque minute.

### Tout ramener à une expression cron

| Planification actuelle  | Expression cron                                         |
| ----------------------- | ------------------------------------------------------- |
| quotidienne à 14:30     | `30 14 * * *`                                           |
| hebdomadaire à 14:30    | `30 14 * * <jour>`, avec le jour de `weekly_day`        |
| cron personnalisé       | inchangé                                                |

⚠️ **Le mode hebdomadaire n'a pas de jour fixe dans Laravel.** La tâche part la première fois que l'heure correspond, puis une fois par semaine à partir de là (`last_scheduled_weekly_run_at`). La colonne `weekly_day` (ignorée par Laravel) fixe le jour : celui de la dernière exécution pour les tâches reprises, celui de la création pour les nouvelles. Le choix du jour s'ajoutera au formulaire (étape 7).

Ce qui disparaît : `ExecuteScheduledBackupTasksCommand`, `eligibleToRunNow()`, `ResetInoperativeBackupTasksCommand`. `last_scheduled_weekly_run_at` reste tenue à jour pour un retour arrière vers Laravel.

### Points de vigilance

| Point                                    | Dans Symfony                                                                                                                                    |
| ---------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------- |
| Rechargement sans oubli                  | ✅ Schedule `stateful` : les minutes tombées pendant un arrêt du worker sont rattrapées. Une minute de plus d'une heure est ignorée               |
| Plusieurs workers du Scheduler           | ✅ Schedule verrouillé                                                                                                                           |
| Pas de double exécution d'une sauvegarde | ✅ Verrou par tâche dans `RunBackupTaskHandler` (composant Lock, durée `BACKUP_JOB_TIMEOUT` + 300 s, prolongée pendant la sauvegarde)            |
| Fuseau horaire                           | UTC, comme dans Laravel                                                                                                                          |
| Prochaine exécution affichée             | `BackupScheduleService::nextRunAfter()`                                                                                                             |
| Lancement manuel                         | Envoi direct de `RunBackupTask` (bouton, API, webhook)                                                                                           |
| Timeout                                  | Messenger n'a pas de timeout par message : timeout sur les commandes SSH du moteur et `--time-limit` / `--memory-limit` sur le worker            |
| Erreurs d'envoi                          | 🟠 Une sauvegarde qui ne part pas n'alerte personne : vérification « dernière sauvegarde trop ancienne » prévue à l'étape 4                      |

### Tâches de maintenance (planning statique)

Chaque commande reçoit `#[AsCronTask]` (schedule `default`) quand elle est portée.

| Commande Laravel actuelle                        | Fréquence                  | Cible                                                      |
| ------------------------------------------------ | -------------------------- | ---------------------------------------------------------- |
| `ExecuteScheduledBackupTasksCommand`             | chaque minute              | **remplacée** (schedule `backups`)                         |
| `ResetInoperativeBackupTasksCommand`             | chaque minute              | **remplacée** (schedule `backups` et verrous)              |
| `VerifyConnectionToRemoteServersCommand`         | toutes les 6 h             | `#[AsCronTask('0 */6 * * *')]`                             |
| `EnsureConnectionToBackupDestinationsCommand`    | toutes les 6 h             | `#[AsCronTask('0 */6 * * *')]`                             |
| `SendSummaryBackupTaskEmails`                    | lundi 07:00                | `#[AsCronTask('0 7 * * 1')]`                               |
| `FetchNewFeatures`                               | 02:00                      | reportée (bandeau des nouveautés)                          |
| `PruneExpired` (Sanctum)                         | 05:00                      | commande maison de purge des jetons                        |
| `SendPersonalAccessTokenExpiringSoon`            | 09:00                      | cron                                                       |
| `NotifyUsersAboutOldBackupCodes`                 | mensuel                    | cron                                                       |
| `ResetQuietModeStatus`                           | 00:00                      | cron                                                       |
| `UnsuspendUsersCommand`                          | 03:00                      | cron                                                       |

## Moteur de sauvegarde

C'est la partie la plus utile à extraire. Elle peut devenir un **bundle indépendant**, réutilisable ailleurs dans la stack.

| Élément actuel                                     | Cible                                                                                     |
| -------------------------------------------------- | ----------------------------------------------------------------------------------------- |
| `Tasks/AbstractBackupTask`, `DatabaseBackupTask`, `FileBackupTask` | Services du bundle, qui reçoivent un **DTO** (connexion, chemins, options) et non l'entité |
| `Destinations/Local`, `S3`, `Sftp`, `SftpConnector` | Inchangés sur le fond (Flysystem, AWS SDK, phpseclib)                                    |
| `Adapters/SFTPAdapter`, `Contracts/*`              | Inchangés                                                                                 |
| Façade `Log`                                       | `Psr\Log\LoggerInterface`                                                                  |
| Façade `Mail`                                      | Supprimée du moteur : le handler envoie les notifications                                 |
| Écriture de `BackupTaskLog`                        | Interface `BackupLogWriter`, implémentée côté application (Doctrine + Mercure)            |
| Exceptions `App\Exceptions\*`                      | Exceptions du bundle                                                                      |

Avec un DTO en entrée, le moteur peut être testé sans base de données et sans framework. On peut même commencer ce découplage **dans le projet Laravel actuel**, avant la migration, sans risque.

## API

Les 38 routes se prêtent bien à API Platform :

| Ressource              | Opérations actuelles                                                                       |
| ---------------------- | ------------------------------------------------------------------------------------------ |
| `BackupTask`           | liste, détail, création, modification, suppression, `status`, `latest-log`, `upcoming`, `run` |
| `BackupDestination`    | CRUD                                                                                       |
| `RemoteServer`         | CRUD, `ssh-key`                                                                            |
| `NotificationStream`   | CRUD                                                                                       |
| `Tag`                  | CRUD                                                                                       |
| `BackupTaskLog`        | liste, détail, suppression                                                                 |
| `User`                 | utilisateur courant                                                                        |
| Jetons                 | `POST sanctum/token`                                                                       |

Points d'attention :

- **Compatibilité des clients.** Le format JSON actuel (`JsonResource` Laravel) diffère de JSON-LD et Hydra. Pour ne pas casser les clients existants, activer le format `json` simple et reproduire les champs des `*Resource`, ou bien versionner l'API (`/api/v2`).
- **Jetons et abilities.** Les jetons Sanctum sont stockés hachés en SHA-256 dans `personal_access_tokens`, avec leurs abilities. Un `AccessTokenHandler` qui lit cette table permet de **garder les jetons existants**. Les abilities deviennent des rôles ou des attributs de Voter.
- **Limites de débit.** Les deux paliers actuels (100/min en lecture, 30/min en écriture) passent au composant RateLimiter.
- **Suivi d'usage.** `TrackAPIUsage` devient un event subscriber.
- **Opérations métier** (`run`, `status`, `latest-log`, `upcoming`) : opérations personnalisées avec State Processor ou Provider.

## Interface

C'est le poste le plus lourd (~40 % de l'effort). Trois options, à trancher selon la stack de l'équipe :

| Option                              | Pour                                                                    | Contre                                                                                       |
| ----------------------------------- | ----------------------------------------------------------------------- | -------------------------------------------------------------------------------------------- |
| **Twig + Live Components + Turbo**  | Le plus proche de Livewire : même modèle de composants côté serveur     | Réécriture des 72 composants un par un                                                        |
| **Front séparé** sur API Platform   | L'API devient la seule interface, et l'interface est réutilisable       | Demande les compétences front de la stack. L'API doit tout couvrir, y compris l'admin et le profil |
| **EasyAdmin** + quelques pages Twig | Très rapide pour les CRUD (serveurs, destinations, tags, scripts…)      | Rendu « back-office ». Le tableau de bord et les logs en direct restent à faire à la main     |

Écrans par domaine (composants Livewire) :

| Domaine                | Composants | Remarque                                                         |
| ---------------------- | ---------: | ---------------------------------------------------------------- |
| Tâches de sauvegarde   |         17 | Formulaires création/modification, copie, logs en direct (Mercure) |
| Profil                 |          9 | Langue, fuseau, 2FA, jetons d'API, connexions OAuth, quiet mode  |
| Scripts                |          8 | Scripts avant et après sauvegarde                                |
| Destinations           |          7 | S3 et SFTP avec test de connexion                                |
| Flux de notification   |          7 | Slack, Teams, Discord, Pushover, Telegram, mail                  |
| Administration         |          7 | Utilisateurs, suspensions                                        |
| Serveurs distants      |          6 | Clé SSH, test de connexion, accès base                           |
| Tags                   |          5 |                                                                  |
| Tableau de bord, stats |          2 | Graphiques Chart.js (réutilisables tels quels)                   |
| Divers                 |          4 |                                                                  |

Le front actuel (Tailwind 3, Chart.js, Tippy, Vite) se réutilise avec **Symfony AssetMapper** ou **Vite** (`pentatrion/vite-bundle`). Les classes Tailwind des vues Blade se recopient dans Twig.

## Plan de migration

Le plan détaillé, avec les décisions prises, est dans [migration-symfony-todo.md](migration-symfony-todo.md). Ce chantier ne modifie que la branche `symfony` : les branches Laravel (`main`, `upgrade13`) sont gérées à part.

| Étape | Contenu                                                                                                                                       | Effort      |
| ----: | --------------------------------------------------------------------------------------------------------------------------------------------- | ----------- |
|     0 | **Décisions et socle** : projet Symfony 8, CI, qualité, inventaire des comportements implicites, matrice de parité.                            | 3 à 5 j     |
|     1 | **Domaine Doctrine** : entités mappées sur le schéma existant, repositories, migration de base. Lecture et écriture des secrets au format Laravel, commande de reprise. | 6 à 9 j     |
|     2 | **Moteur de sauvegarde, découplé et porté** dans `src/BackupEngine/` : DTO en entrée, `LoggerInterface`, sans dépendance au reste de l'application. | 8 à 12 j    |
|     3 | **Planification** : schedule `backups` chaque minute, choix des tâches dues dans `backup_tasks`, `RunBackupTask`, verrous, jour fixe du mode hebdomadaire. | 2 à 4 j     |
|     4 | **Notifications et workers** : Mailer, Notifier (5 canaux), Mercure (remplace Reverb), workers Messenger (remplacent Horizon).               | 6 à 8 j     |
|     5 | **Sécurité** : connexion, `scheb/2fa-bundle`, OAuth, suspensions, état du compte, Voters.                                                     | 6 à 10 j    |
|     6 | **API Platform** : 7 ressources au format JSON actuel, jetons existants, limites de débit.                                                    | 6 à 9 j     |
|     7 | **Interface** : Twig + Live Components, sans Spotlight, Pulse ni la page Experiments.                                                          | 20 à 28 j   |
|     8 | **Recette longue, répétition et bascule** : en local, puis répétition sur le VPS, puis bascule nginx vers le nouveau répertoire.              | 5 à 8 j     |
|       | **Total**                                                                                                                                     | **62 à 94 j** |

Les tests s'écrivent à chaque étape. Les 152 fichiers Pest servent de **liste des comportements à couvrir**, mais leur code n'est pas réutilisable.

Pas de cohabitation : Symfony reste en local jusqu'à la bascule. Le jour J, Laravel est arrêté (scheduler, Horizon, Reverb), la base est reprise par les migrations Doctrine et `app:import-from-laravel`, puis nginx pointe sur le nouveau répertoire. Le retour arrière consiste à restaurer le dump du jour J et à rétablir le lien nginx vers Laravel.

## Risques

| Risque                                                         | Mesure                                                                                                    |
| -------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------- |
| Volume et durée de l'interface                                 | Commencer par EasyAdmin pour les CRUD, et ne réécrire à la main que les écrans à forte valeur              |
| Comportements implicites perdus (scopes, observers, accesseurs) | Lister les observers, événements de modèle et casts avant l'étape 2. S'appuyer sur les tests Pest comme spécification |
| Écart entre la copie locale et la production au jour J          | Rafraîchir régulièrement la copie locale. Noter chaque évolution Laravel à reporter. Répétition générale sur le VPS avec une copie du jour |
| Secrets illisibles après la bascule                            | Format Laravel conservé, vérification des secrets par la reprise sur une copie de la production. Garder `APP_KEY` en lieu sûr |
| 2FA : appareils de confiance et codes de secours               | Reprendre les secrets TOTP. Accepter que les appareils de confiance soient revalidés                       |
| Clients d'API cassés                                           | Format JSON actuel reproduit, vérifié route par route contre Laravel sur la même copie de base             |
| Fin de la synchronisation avec Vanguard d'origine              | Décision assumée. Repérer avant de partir les correctifs du projet d'origine qu'il faut encore récupérer   |

## Questions ouvertes

1. **Interface :** Live Components, front séparé ou EasyAdmin ? Quelle est la cible de la stack ?
2. **Composants maison** à réutiliser : authentification, utilisateurs, notifications, socle d'API ?
3. **API :** faut-il garder le format JSON actuel pour des clients existants ?
4. **Fonctions à abandonner** pour réduire l'effort : Spotlight, Pulse, nouveautés (`FetchNewFeatures`), quiet mode, connexions OAuth ?
5. **Hébergement :** la cible tourne-t-elle sur le même VPS, avec la même base PostgreSQL et le même Redis ?
