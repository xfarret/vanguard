# Migration de Vanguard vers Symfony 8 et API Platform : étude

> **Statut :** étude uniquement, non réalisée.
> **Date :** 2026-12-16. Version de Vanguard étudiée : `1.13.2`, en Laravel 13 (branche `upgrade13`).
> Les versions de paquets citées évoluent : les revérifier avant de lancer le chantier.
> Plan d'action détaillé : [migration-symfony-todo.md](migration-symfony-todo.md).

## Synthèse

|                         |                                                                                                                                                                                         |
| ----------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Objectif**            | Aligner Vanguard sur la stack de l'équipe (Symfony) et réutiliser les composants maison, en premier lieu l'**orchestrateur** de tâches (Symfony Scheduler + Messenger).                  |
| **Faisable ?**          | Oui, mais c'est une **réécriture**, pas une conversion : Livewire, Blade et Eloquent n'ont pas d'équivalent direct.                                                                       |
| **Approche**            | Nouveau projet Symfony 8 construit à côté, sur **le même schéma PostgreSQL**, brique par brique. L'application Laravel tourne jusqu'à la bascule.                                        |
| **Effort estimé**       | **~73 à 110 jours-homme**, soit 3,5 à 5,5 mois pour une personne. L'interface en représente environ 40 %.                                                                                    |
| **Ce qui se réutilise** | La logique du moteur de sauvegarde (Flysystem, phpseclib, AWS SDK et les commandes `pg_dump`/`openssl` restent les mêmes), le schéma de base, les données.                               |
| **Gain principal**      | La planification de Vanguard disparaît au profit de l'orchestrateur, qui gère déjà les plannings dynamiques.                                                                            |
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

**Nouveau projet.** Laravel et Symfony ne peuvent pas cohabiter proprement dans le même noyau. Un projet séparé permet de livrer par étapes sans casser l'application en production.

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

- **A (recommandée) :** une commande de reprise qui déchiffre avec `APP_KEY` et rechiffre au format Symfony (`secrets` + `sodium`, ou un type Doctrine chiffré). Elle tourne une seule fois, au moment de la bascule.
- **B :** réimplémenter le déchiffreur Laravel dans Symfony (une cinquantaine de lignes : payload JSON base64 `iv`/`value`/`mac`). Plus simple, mais garde le format Laravel indéfiniment.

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
| Horizon                                     | Tableau de bord de l'orchestrateur, ou `messenger:stats` / `messenger:failed:*`   |     🟠     |
| Scheduler (11 commandes)                    | **Orchestrateur** (Symfony Scheduler)                                             |     🟢     |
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

## Planification avec l'orchestrateur

C'est la partie qui justifie le mieux la migration.

### Fonctionnement actuel

1. Chaque minute, le scheduler Laravel lance `ExecuteScheduledBackupTasksCommand`.
2. La commande charge les tâches au statut `ready` et garde celles qui doivent tourner maintenant :
   - tâche quotidienne ou hebdomadaire : `time_to_run_at` (HH:MM, en UTC) doit être égal à l'heure courante ;
   - sinon : `custom_cron_expression` doit être dû.
3. `$task->run()` passe la tâche à `running` et envoie `RunDatabaseBackupTaskJob` ou `RunFileBackupTaskJob` dans la file Redis (timeout `BACKUP_JOB_TIMEOUT`).
4. À la fin du job, la tâche repasse à `ready`. Si le worker meurt, `ResetInoperativeBackupTasksCommand` débloque la tâche.

**Limites :** une sauvegarde est perdue si le tick de la minute saute. Le mode hebdomadaire n'a pas de jour fixe (voir plus bas).

### Fonctionnement cible avec l'orchestrateur maison

L'orchestrateur (analysé dans [orchestrateur-analyse.md](orchestrateur-analyse.md)) lit sa table `CronTask` et met à jour le Scheduler à chaque passage du message `Orchestrator`. Pour Vanguard, **chaque `BackupTask` a une `CronTask` associée** :

```text
BackupTask ──(listener Doctrine)──► CronTask (type QUEUE, cron, UTC, enabled, paused)
                                          │  lue toutes les minutes par
                                          ▼
                         Orchestrator ──► ScheduleService::refreshCronTasks() ──► Schedule
                                                                                   │ à l'échéance
                                                                                   ▼
                                                      CronJob(cronTaskId) ──► CronJobService::consume()
                                                                                   │ dispatch
                                                                                   ▼
                                                      RunBackupTaskMessage (transport async « backups »)
                                                                                   │
                                                                                   ▼
                                                                  RunBackupTaskHandler
                                                                  ├─ verrou par tâche (Lock)
                                                                  ├─ moteur de sauvegarde
                                                                  └─ logs, notifications
```

| À écrire côté Vanguard                  | Rôle                                                                                                                                                                                 |
| --------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Colonne `backup_tasks.cron_task_id`     | Lien vers la `CronTask`                                                                                                                                                             |
| `BackupTaskCronSyncListener`            | `postPersist` / `postUpdate` / `postRemove` sur `BackupTask` : crée, met à jour ou supprime la `CronTask` (`ScheduleService::addCronTask()` / `removeCronTask()`)                    |
| `CronTask` d'une sauvegarde             | `type` = QUEUE, `messageClassName` = `CronJob`, `frequency` = cron, `timezone` = `UTC`, `mode` = AUTO, `paused` = pause de la tâche, `config` = `{messageClassName: RunBackupTaskMessage, message: {"backup_task_id": 12}}` |
| `RunBackupTaskMessage`                  | Message routé sur le transport `backups`. Doit respecter le contrat de l'orchestrateur (constructeur `($message, $cronTaskId, $forceMode)`, `getMessage()` / `setMessage()`)        |
| `RunBackupTaskHandler`                  | Prend le verrou, appelle le moteur, écrit le log, envoie les notifications                                                                                                         |
| Schedule statique                       | Les 9 tâches de maintenance restantes (voir le tableau plus bas), dans un `#[AsSchedule]` séparé                                                                                    |

Configuration :

```yaml
# config/services.yaml
parameters:
    orchestrator.frequency: 'every:1 minute'   # obligatoire : sans ce paramètre, l'orchestrateur plante

# config/packages/messenger.yaml
framework:
    messenger:
        transports:
            backups:
                dsn: '%env(MESSENGER_TRANSPORT_DSN)%'
                retry_strategy: { max_retries: 0 }   # pas de nouvel essai automatique d'une sauvegarde
        routing:
            App\Message\RunBackupTaskMessage: backups
```

Workers : **un seul** `messenger:consume scheduler_OrchestratorProvider` (le Schedule n'a pas de `lock()`), et autant de `messenger:consume backups` que de sauvegardes en parallèle souhaitées.

### Tout ramener à une expression cron

| Planification actuelle  | Expression cron                                         |
| ----------------------- | ------------------------------------------------------- |
| quotidienne à 14:30     | `30 14 * * *`                                           |
| hebdomadaire à 14:30    | `30 14 * * <jour>`, le jour devant être choisi (ci-dessous) |
| cron personnalisé       | inchangé                                                |

⚠️ **Le mode hebdomadaire n'a pas de jour fixe aujourd'hui.** La tâche part la première fois que l'heure correspond, puis une fois par semaine à partir de là (`last_scheduled_weekly_run_at`). Le jour n'est stocké nulle part. À la reprise, fixer le jour sur celui de la dernière exécution, et ajouter le choix du jour au formulaire.

Ce qui disparaît : `ExecuteScheduledBackupTasksCommand`, `eligibleToRunNow()`, `cronExpressionMatches()`, `updateScheduledWeeklyRun()`, la colonne `last_scheduled_weekly_run_at`, `ResetInoperativeBackupTasksCommand` et le statut `running` comme verrou.

### Points de vigilance, une fois l'orchestrateur analysé

| Point                                    | Avec l'orchestrateur actuel                                                                                                                                                            |
| ---------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Délai de prise en compte                 | ✅ Égal à `orchestrator.frequency` : le passer à `every:1 minute`                                                                                                                       |
| Détection des changements                | ✅ Cron, fuseau, message, pause et désactivation sont détectés (identifiant du `RecurringMessage`)                                                                                      |
| Pause entre deux rafraîchissements       | ✅ `consume()` revérifie `paused` / `enabled` à l'exécution                                                                                                                             |
| Rechargement sans oubli                  | 🟠 Pas de `stateful()` : les échéances tombées pendant un arrêt du worker (déploiement, plantage) sont perdues. À ajouter dans l'orchestrateur                                         |
| Plusieurs workers du Scheduler           | 🟠 Pas de `lock()` : un seul consommateur du schedule                                                                                                                                  |
| Pas de double exécution d'une sauvegarde | ❌ Rien dans l'orchestrateur : verrou par tâche dans `RunBackupTaskHandler` (composant Lock, TTL supérieur à `BACKUP_JOB_TIMEOUT`)                                                      |
| Fuseau horaire                           | 🟠 `Europe/Paris` par défaut en dur : renseigner `UTC` sur chaque `CronTask`                                                                                                           |
| Prochaine exécution affichée             | À calculer avec `CronExpressionTrigger::fromSpec($cron, null, 'UTC')->getNextRunDate()`, le même trigger que l'orchestrateur                                                          |
| Lancement manuel                         | 🟠 Le mode forcé de l'orchestrateur crée un `BigDataJob` (propre à l'autre application) : envoyer directement `RunBackupTaskMessage`, ou corriger l'orchestrateur d'abord               |
| Timeout                                  | Messenger n'a pas de timeout par message : timeout sur les `Process` (dump, transfert) et `--time-limit` / `--memory-limit` sur le worker                                             |
| Erreurs d'envoi                          | 🟠 Une erreur au dispatch est seulement journalisée : la sauvegarde ne part pas, sans alerte. Prévoir une alerte côté orchestrateur ou une vérification « dernière sauvegarde trop ancienne » |

### Tâches de maintenance (planning statique)

| Commande Laravel actuelle                        | Fréquence                  | Cible                                                      |
| ------------------------------------------------ | -------------------------- | ---------------------------------------------------------- |
| `ExecuteScheduledBackupTasksCommand`             | chaque minute              | **supprimée** (orchestrateur)                              |
| `ResetInoperativeBackupTasksCommand`             | chaque minute              | **supprimée** (verrou)                                     |
| `VerifyConnectionToRemoteServersCommand`         | toutes les 6 h             | `RecurringMessage::every('6 hours')`                       |
| `EnsureConnectionToBackupDestinationsCommand`    | toutes les 6 h             | `RecurringMessage::every('6 hours')`                       |
| `SendSummaryBackupTaskEmails`                    | lundi 07:00                | `RecurringMessage::cron('0 7 * * 1')`                      |
| `FetchNewFeatures`                               | 02:00                      | cron                                                       |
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

| Étape | Contenu                                                                                                                                                                        | Effort      |
| ----: | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | ----------- |
|     0 | **Cadrage** : choix de l'interface, conventions de la stack, intégration de l'orchestrateur. Projet Symfony 8, CI, qualité (PHPStan, Rector, CS).                               | 3 à 5 j     |
|     1 | **Découplage du moteur dans Laravel** (facultatif mais conseillé) : DTO en entrée, `LoggerInterface`, sans façades. Livrable en production, sans risque.                       | 4 à 6 j     |
|     2 | **Domaine Doctrine** : entités mappées sur le schéma existant, repositories, migration de base. Reprise des secrets (commande de rechiffrement).                                | 6 à 9 j     |
|     3 | **Moteur de sauvegarde en bundle** : port du code découplé, tests unitaires sur base et SFTP de test.                                                                          | 6 à 9 j     |
|    4a | **Orchestrateur en bundle** : extraction du code commun à l'autre application, corrections (voir [orchestrateur-analyse.md](orchestrateur-analyse.md)). Profite aux deux projets. | 4 à 6 j     |
|    4b | **Planification** : `CronTask` par `BackupTask` (listener), `RunBackupTaskMessage` et son handler, verrous, tâches de maintenance. Premières sauvegardes réelles depuis Symfony. | 3 à 5 j     |
|     5 | **Notifications** : Mailer (21 mails) et Notifier (5 canaux), logs en direct via Mercure.                                                                                      | 5 à 7 j     |
|     6 | **Sécurité** : connexion, `scheb/2fa-bundle`, OAuth, suspensions, état du compte, Voters.                                                                                      | 6 à 10 j    |
|     7 | **API Platform** : 7 ressources, jetons existants, limites de débit, compatibilité du format.                                                                                  | 6 à 9 j     |
|     8 | **Interface** : 72 composants, selon l'option retenue.                                                                                                                         | 25 à 35 j   |
|     9 | **Recette et bascule** : parité fonctionnelle, reprise en préproduction, arrêt des workers Laravel, démarrage des workers Symfony, suppression des tables Laravel.               | 5 à 8 j     |
|       | **Total**                                                                                                                                                                      | **73 à 110 j** |

Les tests s'écrivent à chaque étape. Les 152 fichiers Pest servent de **liste des comportements à couvrir**, mais leur code n'est pas réutilisable.

À partir de l'**étape 4**, les sauvegardes peuvent tourner depuis Symfony alors que l'interface Laravel sert encore à les configurer. Les deux applications partagent la même base. Il faut alors couper le scheduler et les workers de sauvegarde côté Laravel pour éviter les doubles exécutions.

## Risques

| Risque                                                         | Mesure                                                                                                    |
| -------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------- |
| Volume et durée de l'interface                                 | Commencer par EasyAdmin pour les CRUD, et ne réécrire à la main que les écrans à forte valeur              |
| Comportements implicites perdus (scopes, observers, accesseurs) | Lister les observers, événements de modèle et casts avant l'étape 2. S'appuyer sur les tests Pest comme spécification |
| Double exécution pendant la cohabitation                       | Une seule application planifie à la fois. Verrou par tâche partagé (Lock sur Redis ou PostgreSQL)          |
| Secrets illisibles après la bascule                            | Commande de rechiffrement testée sur une copie de la production. Garder `APP_KEY` en lieu sûr              |
| 2FA : appareils de confiance et codes de secours               | Reprendre les secrets TOTP. Accepter que les appareils de confiance soient revalidés                       |
| Clients d'API cassés                                           | Format `json` compatible, ou `/api/v2` avec une période de recouvrement                                    |
| Fin de la synchronisation avec Vanguard d'origine              | Décision assumée. Repérer avant de partir les correctifs du projet d'origine qu'il faut encore récupérer   |

## Questions ouvertes

1. **Interface :** Live Components, front séparé ou EasyAdmin ? Quelle est la cible de la stack ?
2. **Orchestrateur :** qui porte son extraction en bundle, et l'autre application qui l'utilise peut-elle suivre (voir [orchestrateur-analyse.md](orchestrateur-analyse.md)) ?
3. **Composants maison** à réutiliser en plus de l'orchestrateur : authentification, utilisateurs, notifications, socle d'API ?
4. **API :** faut-il garder le format JSON actuel pour des clients existants ?
5. **Fonctions à abandonner** pour réduire l'effort : Spotlight, Pulse, nouveautés (`FetchNewFeatures`), quiet mode, connexions OAuth ?
6. **Hébergement :** la cible tourne-t-elle sur le même VPS, avec la même base PostgreSQL et le même Redis ?
