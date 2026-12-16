# Plan d'action : migration de Vanguard vers Symfony 8

Suivi d'exécution de l'étude [migration-symfony.md](migration-symfony.md). L'orchestrateur est analysé dans [orchestrateur-analyse.md](orchestrateur-analyse.md).
Cocher au fil de l'eau (`[x]`). Estimation totale : **~73 à 110 jours-homme**.

## Règles du chantier

1. **L'application Laravel reste en production** jusqu'à la bascule (étape 9). Elle ne reçoit plus que des correctifs. Chaque correctif est noté dans la section [Correctifs Laravel à reporter](#correctifs-laravel-à-reporter).
2. **Les deux applications partagent la même base PostgreSQL.** Symfony ne modifie le schéma qu'avec des migrations **additives** (nouvelles colonnes ou tables), que Laravel ignore, jusqu'à la bascule.
3. **Une seule application planifie et exécute les sauvegardes à la fois.** Le passage se fait au jalon 1, en une fois.
4. **Chaque étape a un critère de fin** (« Terminé quand »). On ne passe pas à l'étape suivante tant qu'il n'est pas rempli.
5. **Les tests Pest sont la spécification.** Pour chaque domaine porté, les comportements couverts par les tests Pest sont réécrits en tests Symfony.

## Vue d'ensemble

| Étape | Contenu                                     | Effort    | Dépend de | Jalon                                                    |
| ----: | ------------------------------------------- | --------- | --------- | -------------------------------------------------------- |
|     0 | Décisions et socle Symfony                  | 3 à 5 j   | —         |                                                          |
|     1 | Découplage du moteur, dans Laravel          | 4 à 6 j   | —         | livré en production Laravel                              |
|     2 | Domaine Doctrine                            | 6 à 9 j   | 0         |                                                          |
|     3 | Moteur de sauvegarde en bundle              | 6 à 9 j   | 1, 2      |                                                          |
|    4a | Orchestrateur en bundle                     | 4 à 6 j   | 0         | livré aussi dans l'autre application                     |
|    4b | Planification des sauvegardes               | 3 à 5 j   | 2, 3, 4a  |                                                          |
|     5 | Notifications et logs                       | 5 à 7 j   | 4b        | **Jalon 1 : sauvegardes exécutées par Symfony en production** |
|     6 | Sécurité et comptes                         | 6 à 10 j  | 2         |                                                          |
|     7 | API Platform                                | 6 à 9 j   | 6         | **Jalon 2 : API servie par Symfony**                     |
|     8 | Interface                                   | 25 à 35 j | 6         |                                                          |
|     9 | Recette et bascule                          | 5 à 8 j   | tout      | **Jalon 3 : arrêt de Laravel**                           |

Les étapes 1 et 4a peuvent démarrer tout de suite, en parallèle de l'étape 0. Les étapes 7 et 8 peuvent avancer en parallèle si deux personnes travaillent sur le projet.

---

## 0. Décisions et socle Symfony : 3 à 5 j

### Décisions à prendre (questions ouvertes de l'étude)

- [ ] **Interface** : Live Components + Twig, front séparé sur l'API, ou EasyAdmin + quelques pages Twig
- [ ] **Emplacement du code** : nouveau dépôt (recommandé, la branche `main` reste celle de Laravel), ou dossier dans ce dépôt
- [ ] **Orchestrateur** : qui porte son extraction en bundle, et quand l'autre application passe-t-elle au bundle ?
- [ ] **Composants maison** réutilisés en plus de l'orchestrateur : authentification, utilisateurs, notifications, socle d'API
- [ ] **Format de l'API** : garder le JSON actuel (clients existants) ou passer à `/api/v2`
- [ ] **Fonctions abandonnées** pour réduire l'effort, parmi : Spotlight, Pulse, bandeau des nouveautés (`FetchNewFeatures`), « Year in review », page Experiments (Pennant), vérificateur d'IP de l'admin
- [ ] **Hébergement** : même VPS, même PostgreSQL, même Redis ? Gestion des workers (systemd, Supervisor, conteneurs)

### Inventaire avant de porter

- [ ] Lister les **comportements implicites** des modèles, à reproduire dans Doctrine :
  - [ ] `BackupTask::booted()` : génération de `webhook_token` à la création **et à la lecture** si absent
  - [ ] événements, observers et listeners enregistrés dans `AppServiceProvider`
  - [ ] casts (`encrypted`, dates, enums, JSON), accesseurs, scopes (`ready()`, `notPaused()`…)
- [ ] Lister les **routes hors API** à garder : webhook `webhooks/backup-tasks/{token}/run`, callbacks OAuth, téléchargements
- [ ] Construire la **matrice de parité** : une ligne par fichier de test Pest (152), avec le domaine et l'étape où il sera réécrit

### Socle Symfony

- [ ] Projet Symfony 8 (`symfony new --webapp`), PHP 8.4 ou plus
- [ ] Conventions de la stack : structure des dossiers, namespaces, outils de qualité (PHPStan, Rector, style de code), hooks Git
- [ ] Environnement local : PostgreSQL (**copie anonymisée** de la base de production), Redis, Mailpit
- [ ] Composants : Doctrine, Messenger (transports Redis), Scheduler, Lock, Mailer, Notifier, Cache, Monolog, suivi d'erreurs (Sentry)
- [ ] CI : tests, analyse statique, style de code, sur la même base de test que Laravel (`compose.testing.yaml`)
- [ ] Front : AssetMapper ou Vite (`pentatrion/vite-bundle`), Tailwind 3, Chart.js, Tippy (repris de `package.json`)

**Terminé quand :** les décisions sont notées dans l'étude, le socle tourne en local et la CI passe sur un projet vide.

---

## 1. Découplage du moteur, dans Laravel : 4 à 6 j

Se fait dans **ce projet**, sur une branche partant de `main`, et part en production Laravel. L'objectif est que `app/Services/Backup` puisse être copié dans un bundle presque sans modification.

- [ ] DTO d'entrée `BackupContext` : serveur (hôte, port, utilisateur, clé, tunnel SSH), base (type, nom, utilisateur, mot de passe), chemins, destination, chiffrement, préfixe, rétention
- [ ] `AbstractBackupTask`, `DatabaseBackupTask` et `FileBackupTask` reçoivent le DTO et non plus le modèle `BackupTask`
- [ ] Remplacer la façade `Log` (7 usages) par `Psr\Log\LoggerInterface` injecté
- [ ] Sortir la façade `Mail` du moteur : l'envoi passe par le job, après le retour du moteur
- [ ] Interface `BackupLogWriter` pour l'écriture de `BackupTaskLog` et le streaming des logs, implémentée côté Laravel
- [ ] Interface `DestinationFactory` pour construire `Local`, `S3` et `Sftp` à partir d'une `BackupDestination`
- [ ] Tests unitaires du moteur **sans base de données** (DTO en entrée, faux SFTP et fausse destination)
- [ ] Vérification : `grep -r "Illuminate\|App\\\\Models" app/Services/Backup` ne renvoie plus rien
- [ ] Suite Pest au vert, déploiement en production, une semaine de sauvegardes sans régression

**Terminé quand :** le moteur ne dépend plus de Laravel et tourne en production depuis une semaine.

---

## 2. Domaine Doctrine : 6 à 9 j

### Entités, mappées sur les tables existantes

- [ ] `User`
- [ ] `RemoteServer`
- [ ] `BackupDestination`
- [ ] `BackupTask`, `BackupTaskData`, `BackupTaskLog`
- [ ] `NotificationStream`, `BackupTaskNotificationStream`
- [ ] `Script` (et sa table de liaison avec les tâches)
- [ ] `Tag` et `Taggable` : **relation polymorphe** (`taggable_type` / `taggable_id`), sans équivalent natif dans Doctrine. À traiter avec une entité de liaison et un discriminateur, ou un repository dédié
- [ ] `PersonalAccessToken`, `ApiUsage`
- [ ] `UserConnection`, `UserDismissal`, `UserSuspension`
- [ ] Tables de paquets à garder : two-factor (laragear), audit (`simple-laravel-audit`)
- [ ] Comportements de l'inventaire reproduits (événements Doctrine, méthodes d'entité, repositories)

### Schéma

- [ ] `doctrine:schema:validate` sans écart sur la copie de la base de production
- [ ] Migration de base : `doctrine:migrations:version --add --all` sur le schéma actuel
- [ ] Liste des tables propres à Laravel, à supprimer après la bascule : `jobs`, `failed_jobs`, `job_batches`, `cache`, `cache_locks`, `sessions`, `password_reset_tokens`, `pulse_*`, `migrations`…

### Secrets chiffrés avec `APP_KEY`

- [ ] Type Doctrine `laravel_encrypted` qui lit le format Laravel (JSON base64 `iv` / `value` / `mac`, AES-256-CBC) : nécessaire tant que Laravel tourne
- [ ] Colonnes concernées : `backup_destinations.s3_access_key`, `s3_secret_key`, `s3_bucket_name`, `custom_s3_endpoint` ; `backup_tasks.encryption_password` ; `remote_servers.database_password` ; secrets two-factor
- [ ] Commande `app:secrets:reencrypt` (déchiffre avec `APP_KEY`, rechiffre au format Symfony), testée sur une copie, **à ne lancer qu'à la bascule**

**Terminé quand :** toutes les entités se chargent sans erreur depuis la copie de production, secrets compris, et les tests de repository passent.

---

## 3. Moteur de sauvegarde en bundle : 6 à 9 j

- [ ] Package `vanguard/backup-engine` (ou le nom choisi), installable avec Composer
- [ ] Port du code découplé à l'étape 1 : `Tasks/*`, `Destinations/*`, `Adapters/SFTPAdapter`, `Contracts/*`, exceptions
- [ ] Dépendances : `phpseclib/phpseclib` 3, `league/flysystem` 3, `league/flysystem-aws-s3-v3`, `aws/aws-sdk-php`
- [ ] Commandes externes (`pg_dump -Fc -b`, `mysqldump`, `tar`, `openssl`) inchangées, pour que les sauvegardes restent restaurables par [restore-postgresql-dump.md](restore-postgresql-dump.md)
- [ ] Timeout : `Process::setTimeout()` et commandes longues sur SFTP bornées par `BACKUP_JOB_TIMEOUT`
- [ ] Tests d'intégration : PostgreSQL, MySQL, fichiers, vers local, S3 (MinIO ou Garage) et SFTP, avec et sans chiffrement
- [ ] **Test de non-régression** : une sauvegarde faite par le bundle est restaurable de la même façon qu'une sauvegarde faite par Laravel (même nom de fichier, même format, même chiffrement)

**Terminé quand :** le bundle fait une sauvegarde complète de chaque type vers chaque destination, depuis une commande Symfony de test.

---

## 4a. Orchestrateur en bundle : 4 à 6 j

Voir [orchestrateur-analyse.md](orchestrateur-analyse.md). À faire avec l'équipe de l'autre application.

### Extraction

- [ ] Package `<organisation>/orchestrator-bundle` : `CronTask`, `ScheduleService`, `OrchestratorProvider`, `Orchestrator`, `CronJob`, `CronJobHandler`, dispatcher QUEUE
- [ ] `CronTaskDispatcherInterface` (un service taggé par type) : le type API / BigData reste dans l'autre application
- [ ] `CronJobDispatchingEvent` pour enrichir le message : `parent_job_id`, `big_data_job` et `user` passent dans un listener de l'autre application
- [ ] `CronTaskMessageInterface` à la place de l'instanciation par réflexion selon le nombre de paramètres
- [ ] Paramètres du bundle avec valeurs par défaut : `frequency`, `default_timezone`

### Corrections

- [ ] `consume()` : ignorer une `CronTask` absente (supprimée entre deux rafraîchissements) au lieu de planter
- [ ] `orchestrator.frequency` : valeur par défaut réellement appliquée
- [ ] `->stateful($cache)` sur le Schedule, avec un cache persistant
- [ ] `->lock()` sur le Schedule
- [ ] Erreurs de dispatch relancées (transport d'échec) ou événement d'échec, au lieu d'un simple log
- [ ] `OrchestratorHandler` : niveau `error` au lieu de `debug`
- [ ] Mineurs : `crontTaskId` → `cronTaskId`, messages immuables, nettoyage (`QueueJobMessage`, commentaire, double `getSchedule()`, `StringHelper::startsWith`)

### Validation

- [ ] Tests : ajout, modification, pause, suppression d'une tâche pendant que le Scheduler tourne ; arrêt et redémarrage du worker avec une échéance manquée ; deux workers du Scheduler en même temps
- [ ] L'autre application passe au bundle sans régression

**Terminé quand :** le bundle est publié en version 1.0 et utilisé en production par l'autre application.

---

## 4b. Planification des sauvegardes : 3 à 5 j

### Lien entre BackupTask et CronTask

- [ ] Migration additive : `backup_tasks.cron_task_id`
- [ ] Conversion en expression cron : `daily` + `time_to_run_at` → `MM HH * * *` ; `custom_cron_expression` → tel quel ; fuseau `UTC`
- [ ] **Mode hebdomadaire** : choisir le jour (celui de `last_scheduled_weekly_run_at`, sinon de la dernière sauvegarde) et le stocker. Migration additive `backup_tasks.weekly_day`
- [ ] Commande `app:backup-tasks:sync-cron` : **réconciliation** de toutes les `BackupTask` avec leurs `CronTask` (création, mise à jour, pause, suppression), idempotente
- [ ] Planifier cette commande **chaque minute** tant que Laravel reste l'interface : les modifications faites par Laravel ne déclenchent pas les listeners Doctrine
- [ ] Listener Doctrine `BackupTaskCronSyncListener` pour les modifications faites depuis Symfony

### Exécution

- [ ] `RunBackupTaskMessage` (respecte `CronTaskMessageInterface`), routé sur le transport `backups`, `max_retries: 0`
- [ ] `RunBackupTaskHandler` : verrou par tâche (Lock, TTL supérieur à `BACKUP_JOB_TIMEOUT`), statut `running` / `ready` mis à jour (l'interface Laravel l'affiche), appel du moteur, écriture de `BackupTaskLog`, `last_run_at`
- [ ] Lancement manuel : envoi direct de `RunBackupTaskMessage` (bouton, API `POST backup-tasks/{id}/run`, webhook)
- [ ] Calcul de la prochaine exécution avec `CronExpressionTrigger` (le même que l'orchestrateur)

### Maintenance et workers

- [ ] Schedule statique pour les tâches de maintenance (voir l'étude), **désactivé tant que Laravel les exécute** : elles basculent à l'étape 9
- [ ] Workers : un seul `messenger:consume scheduler_OrchestratorProvider` (et le schedule de réconciliation), N `messenger:consume backups`, avec `--time-limit` et `--memory-limit`, sous systemd ou Supervisor

**Terminé quand :** en préproduction, sur une copie de la base, chaque tâche part à l'heure prévue depuis Symfony, et une modification faite dans l'interface Laravel est prise en compte en moins de 2 minutes.

---

## 5. Notifications et logs : 5 à 7 j

### Mails liés aux sauvegardes (nécessaires au jalon 1)

- [ ] `BackupTaskFailed`, `BackupTasks/OutputMail`, `BackupConnectionFailure`
- [ ] Templates Twig repris des vues Blade, même rendu

### Flux de notification (Notifier)

- [ ] Slack (`symfony/slack-notifier`), Microsoft Teams, Discord, Pushover, Telegram : un bridge officiel pour chacun
- [ ] Lecture de la configuration des `NotificationStream` (webhook, jeton, chat) et des préférences de chaque tâche (succès et/ou échec)
- [ ] Respect du **quiet mode** de l'utilisateur

### Logs en direct

- [ ] Mercure : publication des lignes de log pendant la sauvegarde (utile dès l'étape 8)
- [ ] En mode hybride, l'interface Laravel ne reçoit plus le streaming Reverb : le log s'affiche à la fin (ou au rafraîchissement). À annoncer aux utilisateurs

### Jalon 1 : sauvegardes exécutées par Symfony en production

- [ ] Sauvegarde complète de la base de production
- [ ] Déployer Symfony en production (workers seulement, pas d'interface)
- [ ] Lancer `app:backup-tasks:sync-cron`, vérifier qu'il y a une `CronTask` par `BackupTask` active
- [ ] **Dans Laravel** : retirer `ExecuteScheduledBackupTasksCommand` et `ResetInoperativeBackupTasksCommand` du scheduler, et faire passer le bouton « Lancer » et le webhook par Symfony (dispatch sur le transport `backups`, ou appel HTTP), puis déployer
- [ ] Démarrer les workers Symfony
- [ ] Surveiller pendant une semaine : chaque tâche s'exécute une fois et une seule, les notifications arrivent, les logs sont écrits
- [ ] **Retour arrière** prêt : remettre les deux commandes dans le scheduler Laravel et arrêter les workers Symfony

**Terminé quand :** une semaine de sauvegardes en production exécutées uniquement par Symfony, sans échec ni doublon.

---

## 6. Sécurité et comptes : 6 à 10 j

- [ ] Connexion par formulaire. Les mots de passe bcrypt existants sont acceptés (`password_hashers: auto`)
- [ ] « Se souvenir de moi », réinitialisation du mot de passe
- [ ] 2FA avec `scheb/2fa-bundle` : TOTP (secrets repris de la table laragear), codes de secours, appareils de confiance (revalidation acceptée), `EnforceTwoFactor`
- [ ] Mails 2FA : `EnabledMail`, `DisabledMail`, `AdminDisabledTwoFactorMail`, `BackupCodeConsumedMail`, `LowBackupCodesNoticeMail`, `NoBackupCodesRemainingNoticeMail`, `RegeneratedBackupCodesMail`, `ViewedBackupCodesMail`, `LongstandingTwoFactorFollowUpMail`
- [ ] OAuth avec `knpuniversity/oauth2-client-bundle` : GitHub, GitLab, Bitbucket, liés par `UserConnection`
- [ ] État du compte (`CheckAccountState`), suspensions, levée des suspensions
- [ ] Voters reprenant les 6 policies : `BackupDestination`, `BackupTask`, `NotificationStream`, `RemoteServer`, `Script`, `Tag`
- [ ] Langue et fuseau de l'utilisateur (`UserLanguage`), traductions reprises de `lang/`
- [ ] Journal d'audit (table `simple-laravel-audit`), sessions actives
- [ ] Autres mails de compte : `WelcomeMail`, `DeletionConfirmationMail`, `DeviceAuthenticationLogIn`, `SuspensionLiftedMail`, `QuietModeExpiredMail`

**Terminé quand :** un utilisateur existant se connecte sur Symfony avec son mot de passe et sa 2FA actuels, et les tests de sécurité réécrits passent.

---

## 7. API Platform : 6 à 9 j

- [ ] Ressources : `BackupTask`, `BackupDestination`, `RemoteServer`, `NotificationStream`, `Tag`, `BackupTaskLog`, `User` (utilisateur courant)
- [ ] Opérations métier : `backup-tasks/upcoming`, `{id}/status`, `{id}/latest-log`, `{id}/run`, `ssh-key`
- [ ] Authentification : `AccessTokenHandler` qui lit `personal_access_tokens` (SHA-256), pour **garder les jetons existants** ; abilities → Voters ; `POST sanctum/token` (même chemin, ou chemin documenté)
- [ ] Limites de débit : 100/min en lecture, 30/min en écriture (RateLimiter)
- [ ] Suivi d'usage (`TrackAPIUsage` → event subscriber, table `api_usages`)
- [ ] Format choisi à l'étape 0 : JSON compatible avec les `*Resource` actuels, ou `/api/v2`
- [ ] Tests : un test par route actuelle, en comparant la réponse Laravel et la réponse Symfony sur les mêmes données
- [ ] Mails : `PersonalAccessTokenExpiringSoonMail`

### Jalon 2 : API servie par Symfony

- [ ] Le reverse proxy envoie `/api/*` vers Symfony
- [ ] Surveillance des erreurs pendant une semaine. Retour arrière : renvoyer `/api/*` vers Laravel

**Terminé quand :** l'API est servie par Symfony en production, sans régression pour les clients existants.

---

## 8. Interface : 25 à 35 j

Ordre conseillé : les écrans les plus utilisés d'abord. Pour chaque écran : rendu, actions, validations, droits, et tests repris de la matrice de parité.

- [ ] **Layout** : navigation, fil d'Ariane, messages flash (remplace Toaster), sélecteur de langue, thème
- [ ] **Tableau de bord** : tâches à venir, graphiques Chart.js
- [ ] **Tâches de sauvegarde** (17 composants) : liste et filtres, création, modification (cron, jour hebdomadaire), copie, suppression, lancement, pause, logs en direct (Mercure), historique
- [ ] **Serveurs distants** (6) : CRUD, clé SSH, test de connexion, tunnel, accès base
- [ ] **Destinations** (7) : CRUD, S3 et SFTP, test de connexion
- [ ] **Flux de notification** (7) : CRUD, envoi de test
- [ ] **Scripts** (8) : CRUD, rattachement aux tâches
- [ ] **Tags** (5) : CRUD
- [ ] **Profil** (9) : compte, 2FA, jetons d'API, connexions OAuth, sessions, journal d'audit, quiet mode, aide, et selon les décisions : Experiments, Year in review
- [ ] **Administration** (7) : utilisateurs, suspensions, vérificateur d'IP (selon les décisions)
- [ ] **Divers** : Spotlight (selon les décisions), bandeau des nouveautés, génération des clés SSH
- [ ] Page de statistiques (remplace Pulse, selon les décisions)

**Terminé quand :** toutes les lignes « interface » de la matrice de parité sont couvertes, et une recette fonctionnelle complète est validée en préproduction.

---

## 9. Recette et bascule : 5 à 8 j

### Recette

- [ ] Matrice de parité entièrement cochée
- [ ] Recette en préproduction sur une copie de la base de production : chaque écran, chaque type de sauvegarde, chaque destination, chaque canal de notification, la 2FA, l'OAuth, l'API
- [ ] **Répétition générale** de la bascule en préproduction, chronométrée

### Bascule

- [ ] Annonce aux utilisateurs (créneau, appareils de confiance 2FA peut-être à revalider)
- [ ] Mode maintenance sur Laravel
- [ ] Arrêt du scheduler et des workers Laravel (Horizon, Reverb)
- [ ] Sauvegarde complète de la base, `APP_KEY` mise en lieu sûr
- [ ] `app:secrets:reencrypt`, puis passage des colonnes au type de chiffrement Symfony
- [ ] Activation du schedule de maintenance Symfony ; arrêt de la réconciliation `sync-cron` chaque minute (le listener Doctrine suffit désormais)
- [ ] Le reverse proxy envoie tout le trafic vers Symfony
- [ ] Tests rapides : connexion, 2FA, tableau de bord, lancement manuel d'une sauvegarde, API
- [ ] **Retour arrière** documenté et testé pendant la répétition : restaurer la base et `APP_KEY`, renvoyer le trafic vers Laravel

### Après la bascule

- [ ] Surveillance renforcée pendant deux semaines
- [ ] Suppression des tables propres à Laravel (liste de l'étape 2)
- [ ] Archivage du code Laravel (tag Git), mise à jour du `README` et de la documentation (`docs/`)
- [ ] Mise à jour de [restore-postgresql-dump.md](restore-postgresql-dump.md) si des chemins ou des noms ont changé

**Terminé quand :** Laravel est arrêté et Symfony tourne seul en production depuis deux semaines.

---

## Correctifs Laravel à reporter

Correctifs faits sur l'application Laravel pendant le chantier, à reporter dans Symfony :

| Date | Commit Laravel | Sujet | Reporté dans Symfony |
| ---- | -------------- | ----- | -------------------- |
|      |                |       |                      |
