# Inventaire de l'application Laravel avant portage

> **Date :** 2026-12-16. Code inventorié : branche `upgrade13` (Laravel 13), lu sans modification.
> Fait partie de l'étape 0 du [plan d'action](migration-symfony-todo.md). La matrice de parité des tests est dans [matrice-parite.md](matrice-parite.md).

Ce document liste ce que Symfony doit reproduire alors que le code Laravel ne le montre pas directement : comportements des modèles, règles métier dispersées, journal d'audit, middlewares globaux, temps réel et routes hors API.

## 1. Modèles : comportements implicites

### Vue d'ensemble

| Modèle                         | Table                               | Particularités à reproduire dans Doctrine                                                                                                                             |
| ------------------------------ | ----------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `User`                         | `users`                             | `password` haché (cast `hashed`), audit, 2FA laragear (`TwoFactorAuthenticatable`), jetons Sanctum, Pennant (abandonné), accesseurs `first_name` / `last_name`         |
| `RemoteServer`                 | `remote_servers`                    | `database_password` chiffré **à la main** (`Crypt::encryptString` dans les contrôleurs, pas de cast), audit                                                          |
| `BackupDestination`            | `backup_destinations`               | 4 colonnes chiffrées (cast `encrypted`), `sftp_port` entier, audit                                                                                                   |
| `BackupTask`                   | `backup_tasks`                      | `webhook_token` généré automatiquement et masqué, `encryption_password` chiffré, tags polymorphes, audit, accesseur `webhook_url`                                    |
| `BackupTaskLog`                | `backup_task_logs`                  | scope `finished()`                                                                                                                                                   |
| `BackupTaskData`               | `backup_task_data`                  | aucune                                                                                                                                                               |
| `BackupTaskNotificationStream` | `backup_task_notification_streams`  | table pivot **avec horodatage** (`withTimestamps`)                                                                                                                   |
| `NotificationStream`           | `notification_streams`              | booléens, attributs calculés **ajoutés au JSON** (`formatted_type`, `type_icon`), audit                                                                              |
| `Script`                       | `scripts`                           | clé primaire **UUID** (`HasUuids`), pivot `backup_task_script`                                                                                                       |
| `Tag`                          | `tags`                              | audit                                                                                                                                                                |
| `Taggable`                     | `taggables`                         | relation **polymorphe** (`taggable_type`, `taggable_id`). Seul `BackupTask` utilise `HasTags` aujourd'hui                                                            |
| `PersonalAccessToken`          | `personal_access_tokens`            | modèle Sanctum étendu : `mobile_at`, `last_notification_sent_at`                                                                                                     |
| `ApiUsage`                     | `api_usages`                        | données de graphiques                                                                                                                                                |
| `UserConnection`               | `user_connections`                  | `scopes` en JSON, `token_expires_at`                                                                                                                                 |
| `UserDismissal`                | `user_dismissals`                   | relation polymorphe « légère » (`dismissable_type`, `dismissable_id`), utilisée par le bandeau des nouveautés (reporté)                                               |
| `UserSuspension`               | `user_suspensions`                  | deux liens vers `users` (`suspended_by_admin_id`, `lifted_by_admin_id`)                                                                                              |
| (laragear)                     | `two_factor_authentications`        | secret TOTP et codes de secours chiffrés                                                                                                                             |
| (simple-laravel-audit)         | `audit_logs`                        | voir [Journal d'audit](#3-journal-daudit)                                                                                                                            |

### Événements de modèle

| Modèle        | Événement            | Comportement                                                                                                         | Dans Symfony                                                                                          |
| ------------- | -------------------- | -------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------- |
| `BackupTask`  | `creating`           | génère `webhook_token` (64 caractères aléatoires, unique) s'il est vide                                              | `prePersist`                                                                                          |
| `BackupTask`  | `retrieved`          | génère `webhook_token` **à la lecture** s'il est vide. Le jeton n'est enregistré qu'à la sauvegarde suivante          | **Ne pas reproduire** : `app:import-from-laravel` remplit les jetons vides une fois pour toutes      |
| 6 modèles     | `created`, `updated`, `deleted` | écriture automatique dans `audit_logs` (trait `AuditableModel`)                                         | listener Doctrine (`postPersist`, `postUpdate`, `postRemove`), voir [Journal d'audit](#3-journal-daudit) |

Aucun observer et aucun listener ne sont déclarés dans `app/` (pas de dossier `Observers` ni `Listeners`). `AppServiceProvider` ne fait qu'enregistrer Spotlight (abandonné), la gate `viewPulse` (abandonnée), le service `GreetingService` et le modèle de jeton Sanctum.

### Chiffrement

| Colonne                                                                                         | Mécanisme                                             | Point d'attention pour `app:import-from-laravel`                                                                                          |
| ----------------------------------------------------------------------------------------------- | ----------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------- |
| `backup_destinations` : `s3_access_key`, `s3_secret_key`, `s3_bucket_name`, `custom_s3_endpoint` | cast `encrypted`                                      | —                                                                                                                                         |
| `backup_tasks.encryption_password`                                                              | cast `encrypted`                                      | —                                                                                                                                         |
| `remote_servers.database_password`                                                              | `Crypt::encryptString()` appelé par les contrôleurs   | `isDatabasePasswordEncrypted()` existe parce que **des valeurs en clair peuvent subsister**. La reprise doit accepter les deux cas          |
| `two_factor_authentications` : secret, codes de secours                                         | chiffrement laragear (`APP_KEY`)                      | vérifier le format exact pendant l'étape 1                                                                                                |
| `audit_logs.context`                                                                            | contient des **valeurs déjà chiffrées** (voir plus bas) | remplacées par `[encrypted]` par `app:import-from-laravel` (décision)                                                                         |

### Scopes, à transformer en méthodes de repository

| Modèle                | Scope                                  | Condition                                                                                          |
| --------------------- | -------------------------------------- | -------------------------------------------------------------------------------------------------- |
| `BackupTask`          | `notPaused()`                          | `paused_at IS NULL`                                                                                |
| `BackupTask`          | `ready()`                              | `status = 'ready'`                                                                                 |
| `BackupTaskLog`       | `finished()`                           | `finished_at IS NOT NULL`                                                                          |
| `PersonalAccessToken` | `expiringWithinThreeDays()`            | expire dans les 3 jours                                                                            |
| `PersonalAccessToken` | `needingNotification()`                | expire dans les 3 jours et pas notifié récemment                                                   |
| `Script`              | `prebackupScripts()` / `postbackupScripts()` | `type` = prescript / postscript                                                              |
| `User`                | `optedInToReceiveSummaryEmails()`      | `weekly_summary_opt_in_at IS NOT NULL`                                                             |
| `User`                | `withOutdatedBackupCodes()`            | codes de secours générés il y a plus d'un an                                                       |
| `User`                | `withQuietMode()`                      | `quiet_until IS NOT NULL`                                                                          |
| `UserDismissal`       | `ofType()`                             | `dismissable_type = ?`                                                                             |
| `UserSuspension`      | `active()`                             | suspendue, non levée, sans date de fin ou date de fin future                                        |

### Attributs calculés exposés

- `BackupTask.webhook_url` : URL du webhook (contient le jeton).
- `NotificationStream.formatted_type` et `type_icon` : **ajoutés automatiquement à la sérialisation JSON** (`$appends`). À reproduire dans les DTO de l'API si les clients s'en servent.
- `User.first_name` / `last_name` : découpage du nom.

## 2. Règles métier dispersées

Règles appliquées en dehors du moteur de sauvegarde, à regrouper dans des services Symfony identifiés.

| Règle                                                                                                       | Où dans Laravel                                                        | Dans Symfony                                                                                                                                                                                       |
| ----------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Pas de sauvegarde si le compte de l'utilisateur est suspendu                                                 | `BackupTask::run()`                                                    | `RunBackupTaskHandler`                                                                                                                                                                              |
| Pas de sauvegarde si la tâche est en pause                                                                  | `BackupTask::run()`, `eligibleToRunNow()`                              | `CronJobService::consume()` (déjà fait) + handler                                                                                                                                                  |
| **Une seule sauvegarde à la fois par serveur distant**. Si une autre tourne, l'exécution est **abandonnée sans nouvel essai** | `BackupTask::run()`, `isAnotherTaskRunningOnSameRemoteServer()`        | verrou **par serveur distant** (Lock), en plus du verrou par tâche. Décision : abandon journalisé, comme aujourd'hui |
| Deux tâches d'un même serveur ne peuvent pas avoir la même heure planifiée                                  | règle `UniqueScheduledTimePerRemoteServer` (création, modification, copie) | contrainte de validation Symfony, étendue aux expressions cron (décision)                                                                                                      |
| Les sauvegardes partent sur la file `backup-tasks`                                                          | `BackupTask::run()`                                                    | transport `backups`                                                                                                                                                                                |
| Les notifications partent sur une file dédiée, selon le type de flux                                        | `NotificationStreamable::dispatchNotification()`                       | transport `async`                                                                                                                                                                                  |
| Une notification n'est envoyée que si le flux l'accepte (succès et/ou échec)                                 | `NotificationStreamable::shouldSendNotification()`                     | service de notification                                                                                                                                                                            |
| Webhook de lancement : jeton dans `?token=`, 10 appels par minute et par tâche, réponses 403 / 409 / 429 / 202 | `TriggerRunWebhookController`                                          | contrôleur + RateLimiter. Comparer le jeton avec `hash_equals()` (Laravel utilise `!==`)                                                                                                           |
| Un administrateur est un utilisateur dont l'e-mail figure dans `config('auth.admin_email_addresses')`       | `User::isAdmin()`                                                      | paramètre de configuration + rôle `ROLE_ADMIN` calculé à la connexion                                                                                                                              |
| Un administrateur ne peut pas être suspendu                                                                 | `SuspendUserModal`                                                     | Voter                                                                                                                                                                                              |
| Inscription ouverte ou fermée                                                                               | `USER_REGISTRATION_ENABLED`                                            | paramètre de configuration                                                                                                                                                                         |
| Clé SSH par défaut et sa passphrase                                                                         | `ServerConnectionServiceProvider` (`storage/app/ssh`, `app.ssh.passphrase`) | `SSH_PRIVATE_KEY_PATH` et `SSH_PASSPHRASE` (étape 2). **Les clés SSH de production** (`storage/app/ssh*`) sont à copier à la bascule                                                                                               |

## 3. Journal d'audit

Le trait `AuditableModel` (`motomedialab/simple-laravel-audit`) est utilisé par **6 modèles** : `User`, `RemoteServer`, `BackupDestination`, `BackupTask`, `NotificationStream`, `Tag`.

- À chaque création, modification ou suppression, une ligne est écrite dans `audit_logs` : `message` (« BackupTask Updated »), `context` (JSON : `id`, `class`, et attributs ou `old` / `new`), `ip_address`, `guard`, `user_id`.
- Colonnes exclues de l'audit :

  | Modèle              | Colonnes exclues                                                                                                     |
  | ------------------- | -------------------------------------------------------------------------------------------------------------------- |
  | tous (par défaut)   | `created_at`, `updated_at`                                                                                           |
  | `User`              | `quiet_until`, `last_two_factor_at`, `last_two_factor_ip`, `two_factor_verified_token`                               |
  | `RemoteServer`      | `connectivity_status`, `marked_for_deletion_at`                                                                      |
  | `BackupDestination` | `status`                                                                                                             |
  | `BackupTask`        | `status`, `run_webhook_last_used_at`, `webhook_token`, `favourited_at`, `paused_at`                                  |

- ⚠️ **Données sensibles dans `audit_logs`** : l'observer enregistre les valeurs **brutes**. On y trouve donc les **hachés de mot de passe** des utilisateurs (`password` n'est pas exclu) et les **valeurs chiffrées** des clés S3, des mots de passe de bases et des mots de passe de chiffrement.
  - Dans Symfony : exclure aussi `password`, les colonnes chiffrées et les jetons.
  - Pour l'existant : `app:import-from-laravel` purge ces clés du `context` (décision).
- La page « Journal d'audit » du profil lit cette table : le format `message` / `context` doit être conservé pour afficher l'historique existant.

## 4. Configuration globale des requêtes

| Élément Laravel                                                                                  | Dans Symfony                                                                         |
| ------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------ |
| `UserLanguage` ajouté à **toutes** les routes : langue de l'utilisateur connecté                  | subscriber `kernel.request` (locale)                                                 |
| Protection CSRF sauf sur `/webhooks/*`                                                           | CSRF des formulaires ; route de webhook sans session ni CSRF                          |
| 404 sur `/webhooks/*` : réponse JSON `{"message": "Record not found."}`                          | gestionnaire d'exception limité à ce préfixe                                          |
| Pages authentifiées : `auth` + `two-factor` (`EnforceTwoFactor`) + `account-disabled` (`CheckAccountState`) | firewall + `scheb/2fa-bundle` + subscriber d'état du compte                  |
| Pages d'édition : `can:update,<modèle>`                                                          | `#[IsGranted('update', 'objet')]` + Voters                                            |
| API : `abilities` / `ability` (Sanctum, `CustomCheckForAnyAbility`), `TrackAPIUsage`, `throttle:100,1` / `throttle:30,1` | étape 6                                                    |
| Pages admin : vérification `isAdmin()` **dans chaque composant**, pas dans les routes            | `access_control` sur `/admin` + `ROLE_ADMIN`                                          |
| Sondes de santé `/up`                                                                            | route `/up` (ou `/health`), pour la supervision                                       |
| Sentry (`Integration::handles`)                                                                   | `sentry/sentry-symfony`                                                               |

## 5. Temps réel : canaux Reverb vers Mercure

| Canal privé Laravel          | Autorisation                         | Topic Mercure proposé                     |
| ---------------------------- | ------------------------------------ | ----------------------------------------- |
| `backup-tasks.{id}`          | propriétaire de la tâche             | `/backup-tasks/{id}`                      |
| `backup-task-log.{id}`       | propriétaire de la tâche             | `/backup-tasks/{id}/log`                  |
| `new-backup-task-log.{id}`   | propriétaire de la tâche             | `/backup-tasks/{id}/logs`                 |
| `remote-servers.{id}`        | propriétaire du serveur              | `/remote-servers/{id}`                    |
| `backup-destinations.{id}`   | propriétaire de la destination       | `/backup-destinations/{id}`               |

Événements diffusés : `BackupTaskStatusChanged`, `StreamBackupTaskLogEvent`, `CreatedBackupTaskLog`, `RemoteServerConnectivityStatusChanged`, `BackupDestinationConnectionCheck`. Les topics sont privés : le jeton d'abonnement Mercure ne doit lister que les ressources de l'utilisateur.

## 6. Routes hors API

### À porter

| Méthode | Chemin                                               | Rôle                                                   | Étape |
| ------- | ---------------------------------------------------- | ------------------------------------------------------ | ----: |
| GET     | `/`                                                  | redirection (tableau de bord ou connexion)             | 7     |
| GET     | `/login`, `/register`, `/forgot-password`, `/reset-password/{token}` | authentification | 5 |
| GET     | `/two-factor-challenge`                              | saisie du code 2FA                                     | 5     |
| GET     | `/auth/{github,gitlab,bitbucket}` et `/callback`     | connexion OAuth. **URL de callback à conserver** ou à redéclarer chez chaque fournisseur | 5 |
| POST    | `/webhooks/backup-tasks/{backupTask}/run?token=…`    | lancement d'une sauvegarde par webhook. **Chemin à conserver** : il est configuré chez des tiers (CI, scripts) | 6 |
| GET     | `/overview`                                          | tableau de bord                                        | 7     |
| GET     | `/backup-tasks`, `/create`, `/edit/{id}`             | tâches                                                 | 7     |
| GET     | `/remote-servers`, `/create`, `/edit/{id}`           | serveurs                                               | 7     |
| GET     | `/backup-destinations`, `/create`, `/edit/{id}`      | destinations                                           | 7     |
| GET     | `/notification-streams`, `/create`, `/edit/{id}`     | flux de notification                                   | 7     |
| GET     | `/scripts`, `/create`, `/edit/{id}`                  | scripts                                                | 7     |
| GET     | `/tags`, `/create`, `/edit/{id}`                     | tags                                                   | 7     |
| GET     | `/statistics`                                        | statistiques                                           | 7     |
| GET     | `/profile`, `/profile/{api,audit-logs,connections,help,mfa,quiet-mode,sessions,year-in-review}`, `/profile/remove` | profil | 7 |
| GET     | `/admin/users`, `/admin/ip-checker/{ip?}`, `/admin/instance-details` | administration                         | 7     |
| GET     | `/up`                                                | santé                                                  | 0     |

Conserver les mêmes chemins évite de casser les favoris et les liens déjà envoyés par mail.

### Non portées

| Chemin                                   | Raison                                                                 |
| ---------------------------------------- | ---------------------------------------------------------------------- |
| `/horizon/*`                             | Horizon abandonné (suivi Messenger, étape 4)                           |
| `/pulse`                                 | Pulse abandonné                                                        |
| `/profile/experiments`                   | page Experiments abandonnée                                            |
| `/broadcasting/auth`                     | remplacé par le jeton d'abonnement Mercure                             |
| `/livewire/*`                            | propre à Livewire (Live Components a ses propres routes)               |
| `/sanctum/csrf-cookie`                   | propre à Sanctum (API en jetons, sans cookie)                          |
| `/_debugbar/*`                           | développement uniquement (Symfony Profiler)                            |
| `/verify-email`, `/verify-email/{id}/{hash}` | la vérification de l'e-mail n'était exigée nulle part (`User` n'implémente pas `MustVerifyEmail`) |
| `/confirm-password`                      | aucune route n'utilisait le middleware `password.confirm`              |

## 7. Commandes Artisan

| Commande                                   | Devenir                                                                 |
| ------------------------------------------ | ----------------------------------------------------------------------- |
| `vanguard:execute-scheduled-backup-tasks`  | remplacée par le schedule `backups` (étape 3)                           |
| `vanguard:reset-inoperative-backup-tasks`  | remplacée par les verrous et le schedule `backups` (étape 3)            |
| 7 commandes de maintenance planifiées (`verify-connection-to-remote-servers`, `ensure-connection-to-backup-destinations`, `dispatch-summary-emails`, `tokens-expiring-soon`, `notify-old-backup-codes`, `reset-quiet-mode`, `unsuspend-users`) + purge des jetons expirés (Sanctum `PruneExpired`) | `#[AsCronTask]` sur chaque commande portée (étapes 4 et 5). La purge s'appelle `vanguard:prune-expired-tokens` |
| `vanguard:fetch-new-features`              | reportée (bandeau des nouveautés)                                       |
| `vanguard:generate-ssh-key`                | porté (étape 2), même nom                                               |
| `vanguard:validate-s3-connection`          | porté (étape 4), même nom                                               |
| `vanguard:disable-two-factor`, `vanguard:disable-user-account {user}` | porté (étape 5), même nom |
| `vanguard:version`                         | porté (étape 5), même nom                                               |
| `vanguard:refresh`                         | **non portée** : préparation d'un déploiement Laravel (caches, migrations). Remplacée par le script de déploiement Symfony |

## Décisions prises (2026-12-16)

1. **Sauvegarde bloquée par une autre sauvegarde sur le même serveur** : abandonnée et journalisée, sans nouvel essai, comme aujourd'hui.
2. **Données sensibles dans `audit_logs`** : purgées par `app:import-from-laravel` (`password`, colonnes chiffrées, jetons), et exclues de l'audit Symfony.
3. **Heure unique par serveur** : étendue aux tâches en cron personnalisé (aucune exécution à la même minute sur les 366 prochains jours).
