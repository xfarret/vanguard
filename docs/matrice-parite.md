# Matrice de parité des tests

> **Date :** 2026-12-16. Source : les fichiers de tests Pest de la branche `upgrade13` (lus, non modifiés).
> Fait partie de l'étape 0 du [plan d'action](migration-symfony-todo.md). Voir aussi l'[inventaire de l'application Laravel](inventaire-laravel.md).

Chaque ligne est un fichier de tests Pest. Les comportements qu'il couvre doivent être couverts par des tests Symfony à l'étape indiquée. Cocher la case quand c'est fait.

Le nombre de tests est celui des appels `it()` / `test()` dans le fichier (les jeux de données peuvent en produire plus à l'exécution).

La dernière colonne nomme les tests Symfony qui reprennent le fichier. Un nom sans dossier est dans `tests/Unit/BackupEngine/`. Une case reste vide tant qu'une partie du fichier attend une autre étape.

## Synthèse

**145 fichiers, 1221 tests.**

| Statut | Fichiers | Tests | Signification |
| --- | ---: | ---: | --- |
| À réécrire | 135 | 1155 | comportement à couvrir dans Symfony |
| Remplacé | 3 | 16 | comportement remplacé par un autre mécanisme : écrire les tests du nouveau mécanisme |
| Reporté | 3 | 26 | fonction reportée après la bascule |
| Non porté | 4 | 24 | fonction abandonnée : rien à écrire |

Fichiers à réécrire, par étape du plan (un fichier qui couvre deux étapes est compté dans la combinaison) :

| Étape | Fichiers | Tests |
| --- | ---: | ---: |
| 0 | 1 | 5 |
| 1 | 5 | 90 |
| 1, 3 | 1 | 155 |
| 1, 4 | 1 | 29 |
| 1, 5 | 4 | 50 |
| 2 | 18 | 192 |
| 2, 3 | 1 | 3 |
| 2, 4 | 5 | 15 |
| 3 | 1 | 6 |
| 4 | 5 | 15 |
| 4, 5 | 6 | 30 |
| 5 | 9 | 51 |
| 5, 7 | 4 | 50 |
| 6 | 15 | 149 |
| 6, 7 | 1 | 8 |
| 7 | 58 | 307 |

## Fichiers

| ✓ | Fichier (`tests/…`) | Tests | Domaine | Étape | Statut | Remarque |
| :-: | --- | ---: | --- | --- | --- | --- |
| [x] | `Fakes/ServerConnection/ServerConnectionFakeTest.php` | 26 | Moteur | 2 | À réécrire | remplacé par les doublures `tests/Unit/BackupEngine/Fake/` (faux SFTP, fausse destination) |
| [x] | `Feature/Admin/IPChecker/IPCheckerPageRenderTest.php` | 3 | Interface (admin) | 7 | À réécrire | `tests/Controller/Ui/Admin/IpCheckerTest` |
| [x] | `Feature/Admin/IPChecker/IPCheckerTest.php` | 10 | Interface (admin) | 7 | À réécrire | `tests/Controller/Ui/Admin/IpCheckerTest` |
| [x] | `Feature/Admin/User/SuspendUserTest.php` | 12 | Interface (admin) | 7 | À réécrire | `tests/Controller/Ui/Admin/UsersTest` |
| [x] | `Feature/Admin/User/UnsuspendUserTest.php` | 2 | Interface (admin) | 7 | À réécrire | `tests/Controller/Ui/Admin/UsersTest` |
| [x] | `Feature/Admin/User/UserPageRenderTest.php` | 3 | Interface (admin) | 7 | À réécrire | `tests/Controller/Ui/Admin/UsersTest` |
| [x] | `Feature/Auth/AuthenticateDeviceTest.php` | 7 | API | 6 | À réécrire | `tests/Api/DeviceTokenApiTest` |
| [x] | `Feature/Auth/AuthenticationTest.php` | 5 | Sécurité | 5 | À réécrire | `tests/Controller/Security/AuthenticationTest` (« navigation menu » : étape 7) |
| [x] | `Feature/Auth/EmailVerificationTest.php` | 3 | Sécurité | 5 | Non porté | la vérification de l'e-mail n'était exigée nulle part (`User` n'implémente pas `MustVerifyEmail`) |
| [x] | `Feature/Auth/PasswordConfirmationTest.php` | 3 | Sécurité | 5 | Non porté | aucune route n'utilisait le middleware `password.confirm` |
| [x] | `Feature/Auth/PasswordResetTest.php` | 4 | Sécurité | 5 | À réécrire | `tests/Controller/Security/PasswordResetTest` |
| [x] | `Feature/Auth/PasswordUpdateTest.php` | 2 | Sécurité | 5 | À réécrire | `tests/Controller/Ui/Profile/ProfileTest` |
| [x] | `Feature/Auth/RegistrationTest.php` | 2 | Sécurité | 5 | À réécrire | `tests/Controller/Security/RegistrationTest` |
| [x] | `Feature/Auth/TwoFactorTest.php` | 25 | Sécurité | 5 | À réécrire | `tests/Controller/Security/TwoFactorTest`, `tests/Unit/Security/TwoFactor/TotpTest`. Activation, désactivation et codes régénérés depuis le profil : `tests/Controller/Ui/Profile/TwoFactorTest` |
| [x] | `Feature/Auth/WelcomeMailTest.php` | 1 | Sécurité | 5 | À réécrire | `tests/Controller/Security/RegistrationTest` |
| [x] | `Feature/BackupDestinations/Actions/CheckS3ConnectionTest.php` | 3 | Contrôles de connexion | 2, 4 | À réécrire | `tests/Integration/BackupEngine/ConnectionCheckerIntegrationTest` (Garage), `tests/Integration/Service/Connection/ConnectionCheckServiceTest` |
| [x] | `Feature/BackupDestinations/Api/BackupDestinationsAPITest.php` | 16 | API | 6 | À réécrire | `tests/Api/BackupDestinationApiTest` |
| [x] | `Feature/BackupDestinations/Commands/EnsureConnectionToBackupDestinationsCommandTest.php` | 3 | Contrôles de connexion | 2, 4 | À réécrire | `tests/Integration/Service/Connection/ConnectionCheckServiceTest` |
| [x] | `Feature/BackupDestinations/Commands/ValidateS3ConnectionCommandTest.php` | 4 | Contrôles de connexion | 2, 4 | À réécrire | `tests/Integration/Service/Connection/ConnectionCheckServiceTest` |
| [x] | `Feature/BackupDestinations/Livewire/CheckConnectionButtonTest.php` | 3 | Interface | 7 | À réécrire | `tests/Controller/Ui/BackupDestinationsTest` |
| [x] | `Feature/BackupDestinations/Livewire/CreateBackupDestinationFormTest.php` | 4 | Interface | 7 | À réécrire | `tests/Controller/Ui/BackupDestinationsTest` |
| [x] | `Feature/BackupDestinations/Livewire/DeleteBackupDestinationFormTest.php` | 3 | Interface | 7 | À réécrire | `tests/Controller/Ui/BackupDestinationsTest` |
| [x] | `Feature/BackupDestinations/Livewire/IndexItemTest.php` | 4 | Interface | 7 | À réécrire | `tests/Controller/Ui/BackupDestinationsTest` |
| [x] | `Feature/BackupDestinations/Livewire/UpdateBackupDestinationFormTest.php` | 4 | Interface | 7 | À réécrire | `tests/Controller/Ui/BackupDestinationsTest` |
| [x] | `Feature/BackupDestinations/Pages/CreatePageTest.php` | 2 | Interface | 7 | À réécrire | `tests/Controller/Ui/BackupDestinationsTest` |
| [x] | `Feature/BackupDestinations/Pages/EditPageTest.php` | 3 | Interface | 7 | À réécrire | `tests/Controller/Ui/BackupDestinationsTest` |
| [x] | `Feature/BackupDestinations/Pages/IndexPageTest.php` | 2 | Interface | 7 | À réécrire | `tests/Controller/Ui/BackupDestinationsTest` |
| [x] | `Feature/BackupDestinations/Sftp/SftpBackupFlowTest.php` | 6 | Moteur | 2 | À réécrire | `Destination/SftpDestinationTest`, `Destination/DefaultDestinationFactoryTest`, `BackupEngineTest` (rotation) |
| [x] | `Feature/BackupDestinations/Sftp/SftpConnectionTest.php` | 11 | Moteur | 2 | À réécrire | connexion : `Destination/DefaultDestinationFactoryTest`, `tests/Integration/BackupEngine/KeySshConnectorTest`. Joignabilité : `ConnectionCheckerTest`, `tests/Integration/BackupEngine/ConnectionCheckerIntegrationTest` |
| [x] | `Feature/BackupDestinations/Sftp/SftpFormsAndApiTest.php` | 8 | API / Interface | 6, 7 | À réécrire | API : `tests/Api/BackupDestinationApiTest`. Formulaire : `tests/Controller/Ui/BackupDestinationsTest` |
| [x] | `Feature/BackupTasks/Api/BackupRunTaskAPITest.php` | 10 | API | 6 | À réécrire | `tests/Api/BackupTaskOperationsApiTest` |
| [x] | `Feature/BackupTasks/Api/BackupTaskApiTest.php` | 21 | API | 6 | À réécrire | `tests/Api/BackupTaskApiTest` |
| [x] | `Feature/BackupTasks/Api/BackupTaskLatestLogAPITest.php` | 6 | API | 6 | À réécrire | `tests/Api/BackupTaskOperationsApiTest` |
| [x] | `Feature/BackupTasks/Api/BackupTaskLogApiTest.php` | 6 | API | 6 | À réécrire | `tests/Api/BackupTaskOperationsApiTest` |
| [x] | `Feature/BackupTasks/Api/BackupTaskScheduledListTest.php` | 4 | API | 6 | À réécrire | `tests/Api/BackupTaskOperationsApiTest` (écart : les tâches de l'utilisateur seulement) |
| [x] | `Feature/BackupTasks/Api/BackupTaskStatusAPITest.php` | 5 | API | 6 | À réécrire | `tests/Api/BackupTaskOperationsApiTest` |
| [x] | `Feature/BackupTasks/Commands/ExecuteScheduledBackupTasksCommandTest.php` | 4 | Planification | 3 | Remplacé | schedule `backups` : `Integration/MessageHandler/RunDueBackupTasksHandlerTest`, `Unit/Service/Backup/BackupScheduleServiceTest`, `Unit/Scheduler/BackupScheduleTest` |
| [x] | `Feature/BackupTasks/Commands/ResetInoperativeBackupTasksCommandTest.php` | 6 | Planification | 3 | Remplacé | remise à zéro et verrous : `Integration/MessageHandler/RunDueBackupTasksHandlerTest`, `Integration/MessageHandler/RunBackupTaskHandlerTest` |
| [x] | `Feature/BackupTasks/DatabaseConnection/DatabaseConnectionFieldsTest.php` | 7 | Moteur | 2 | À réécrire | champs de connexion à la base. Moteur : `tests/Integration/Service/Backup/BackupRequestFactoryTest`. API : `tests/Api/BackupTaskApiTest`. Formulaire : `tests/Controller/Ui/BackupTaskFormsTest` |
| [x] | `Feature/BackupTasks/Livewire/ClearLogButtonTest.php` | 2 | Interface | 7 | À réécrire | `tests/Controller/Ui/BackupTaskListTest` |
| [x] | `Feature/BackupTasks/Livewire/CopyTaskTest.php` | 9 | Interface | 7 | À réécrire | `tests/Controller/Ui/BackupTaskListTest` |
| [x] | `Feature/BackupTasks/Livewire/CreateBackupTaskFormTest.php` | 17 | Interface | 7 | À réécrire | `tests/Controller/Ui/BackupTaskFormsTest` |
| [x] | `Feature/BackupTasks/Livewire/DeleteBackupTaskFormTest.php` | 3 | Interface | 7 | À réécrire | `tests/Controller/Ui/BackupTaskFormsTest` |
| [x] | `Feature/BackupTasks/Livewire/DeleteBackupTaskLogButtonTest.php` | 3 | Interface | 7 | À réécrire | `tests/Controller/Ui/BackupTaskListTest` |
| [x] | `Feature/BackupTasks/Livewire/IndexItemTest.php` | 3 | Interface | 7 | À réécrire | `tests/Controller/Ui/BackupTaskListTest` |
| [x] | `Feature/BackupTasks/Livewire/LogModalTest.php` | 7 | Interface | 7 | À réécrire | `tests/Controller/Ui/BackupTaskListTest` |
| [x] | `Feature/BackupTasks/Livewire/RunTaskButtonTest.php` | 3 | Interface | 7 | À réécrire | `tests/Controller/Ui/BackupTaskListTest` |
| [x] | `Feature/BackupTasks/Livewire/TogglePauseButtonTest.php` | 5 | Interface | 7 | À réécrire | `tests/Controller/Ui/BackupTaskListTest` |
| [x] | `Feature/BackupTasks/Livewire/UpdateBackupTaskFormTest.php` | 16 | Interface | 7 | À réécrire | `tests/Controller/Ui/BackupTaskFormsTest` |
| [x] | `Feature/BackupTasks/Mail/TaskFailureMailTest.php` | 1 | Notifications | 4 | À réécrire | `tests/Integration/Notification/BackupTaskNotifierTest`, `tests/Integration/Service/Backup/BackupRunnerServiceTest` |
| [x] | `Feature/BackupTasks/Pages/CreatePageTest.php` | 2 | Interface | 7 | À réécrire | `tests/Controller/Ui/BackupTaskFormsTest` |
| [x] | `Feature/BackupTasks/Pages/EditPageTest.php` | 3 | Interface | 7 | À réécrire | `tests/Controller/Ui/BackupTaskFormsTest` |
| [x] | `Feature/BackupTasks/Pages/IndexPageTest.php` | 2 | Interface | 7 | À réécrire | `tests/Controller/Ui/BackupTaskListTest` |
| [x] | `Feature/BackupTasks/Timeout/BackupJobTimeoutTest.php` | 3 | Moteur | 2, 3 | À réécrire | timeout des Process. Configuration : `EngineSettingsTest`, `Remote/RemoteCommandsTest`. Tâche bloquée : `Integration/MessageHandler/RunDueBackupTasksHandlerTest` |
| [x] | `Feature/BackupTasks/Webhooks/BackupTaskWebhookTest.php` | 7 | Planification | 6 | À réécrire | webhook de lancement : `tests/Controller/TriggerRunWebhookControllerTest` |
| [x] | `Feature/Connections/BitbucketTest.php` | 4 | Sécurité | 5 | À réécrire | `tests/Controller/Security/OAuthTest` |
| [x] | `Feature/Connections/GitHubTest.php` | 4 | Sécurité | 5 | À réécrire | `tests/Controller/Security/OAuthTest` |
| [x] | `Feature/Connections/GitLabTest.php` | 4 | Sécurité | 5 | À réécrire | `tests/Controller/Security/OAuthTest` |
| [x] | `Feature/Console/Commands/CheckVersionTest.php` | 5 | Console | 0 | À réécrire | `tests/Integration/Command/TokenAndVersionCommandsTest` |
| [x] | `Feature/Console/Commands/DisableTwoFactorAuthTest.php` | 4 | Console / maintenance | 4, 5 | À réécrire | `tests/Integration/Command/AccountCommandsTest` |
| [ ] | `Feature/Console/Commands/FetchNewFeaturesTest.php` | 11 | Nouveautés | après | Reporté | bandeau des nouveautés |
| [x] | `Feature/Console/Commands/GenerateSSHKeyCommandTest.php` | 2 | Moteur (SSH) | 2 | À réécrire | `tests/Integration/Command/GenerateSshKeyCommandTest` |
| [x] | `Feature/Console/Commands/NotifyUsersAboutOldBackupCodesTest.php` | 4 | Console / maintenance | 4, 5 | À réécrire | `tests/Integration/Command/AccountCommandsTest` |
| — | `Feature/Console/Commands/RefreshApplicationForDeploymentTest.php` | 7 | Console | — | Non porté | remplacé par le script de déploiement |
| [x] | `Feature/Console/Commands/ResetQuietModeStatusTest.php` | 6 | Console / maintenance | 4, 5 | À réécrire | `tests/Integration/Command/AccountCommandsTest` |
| [x] | `Feature/Console/Commands/SendPersonalAccessTokenExpiringSoonTest.php` | 7 | Console / maintenance | 4, 5 | À réécrire | `tests/Integration/Command/TokenAndVersionCommandsTest` |
| [x] | `Feature/Console/Commands/SendSummaryBackupTaskEmailsTest.php` | 6 | Notifications | 4 | À réécrire | `tests/Integration/Command/SendSummaryEmailsCommandTest` |
| [x] | `Feature/Console/Commands/SuspendUserAccountTest.php` | 6 | Console / maintenance | 4, 5 | À réécrire | `tests/Integration/Command/AccountCommandsTest` |
| [x] | `Feature/Console/Commands/UnsuspendUsersCommandTest.php` | 3 | Console / maintenance | 4, 5 | À réécrire | `tests/Integration/Command/AccountCommandsTest` (avec le traitement de `LiftSuspension`) |
| [x] | `Feature/Livewire/Other/GenerateSSHKeysButtonTest.php` | 3 | Moteur (SSH) | 2 | À réécrire | `tests/Controller/Ui/GenerateSshKeysButtonTest` |
| [ ] | `Feature/Livewire/Other/NewFeatureBannerTest.php` | 10 | Nouveautés | après | Reporté | bandeau des nouveautés |
| [x] | `Feature/Livewire/StatisticsPageTest.php` | 3 | Interface | 7 | À réécrire | `tests/Controller/Ui/StatisticsTest` |
| [x] | `Feature/Mail/SummaryBackupMailTest.php` | 5 | Notifications | 4 | À réécrire | `tests/Integration/Command/SendSummaryEmailsCommandTest` |
| [x] | `Feature/Mail/UnsuspendMailTest.php` | 1 | Notifications | 4 | À réécrire | `tests/Integration/Mail/AccountMailsTest` |
| [x] | `Feature/Middleware/APIUsageTrackingTest.php` | 4 | API | 6 | À réécrire | `tests/Api/AccountApiTest` |
| [x] | `Feature/NotificationStreams/Api/NotificationStreamApiTest.php` | 16 | API | 6 | À réécrire | `tests/Api/NotificationStreamApiTest` |
| [x] | `Feature/NotificationStreams/Livewire/Buttons/RemoveNotificationStreamTest.php` | 3 | Interface | 7 | À réécrire | `tests/Controller/Ui/NotificationStreamsTest` |
| [x] | `Feature/NotificationStreams/Livewire/Forms/CreateNotificationStreamTest.php` | 24 | Interface | 7 | À réécrire | `tests/Controller/Ui/NotificationStreamsTest` |
| [x] | `Feature/NotificationStreams/Livewire/Forms/UpdateNotificationStreamTest.php` | 18 | Interface | 7 | À réécrire | `tests/Controller/Ui/NotificationStreamsTest` |
| [x] | `Feature/NotificationStreams/Livewire/IndexTest.php` | 2 | Interface | 7 | À réécrire | `tests/Controller/Ui/NotificationStreamsTest` |
| [x] | `Feature/Other/AdminInstanceDetailsTest.php` | 3 | Interface (admin) | 7 | À réécrire | `tests/Controller/Ui/Admin/InstanceDetailsTest` |
| [x] | `Feature/Other/Api/ViewPublicSSHKeyTest.php` | 3 | API | 6 | À réécrire | `tests/Api/AccountApiTest` |
| [x] | `Feature/Other/LanguageTest.php` | 1 | Interface | 7 | À réécrire | `tests/Controller/Security/UserLanguageTest` |
| — | `Feature/Other/LaravelPackagePageAuthorizationTest.php` | 6 | Admin | 4, 7 | Non porté | pas de page web Horizon ni Pulse : la page des détails de l'instance dit si un worker Messenger tourne (`tests/Controller/Ui/Admin/InstanceDetailsTest`). Voir [workers.md](workers.md) |
| [x] | `Feature/Profile/Api/UserAPITest.php` | 8 | API | 6 | À réécrire | `tests/Api/AccountApiTest` |
| [x] | `Feature/Profile/ApiTokenManagerTest.php` | 21 | Sécurité / Interface | 5, 7 | À réécrire | `tests/Controller/Ui/Profile/ApiTokenTest` |
| [x] | `Feature/Profile/AuditLogsTest.php` | 2 | Interface (profil) | 7 | À réécrire | `tests/Controller/Ui/Profile/AuditLogsTest` |
| [x] | `Feature/Profile/ConnectionsTest.php` | 12 | Sécurité / Interface | 5, 7 | À réécrire | `tests/Controller/Ui/Profile/ConnectionsTest` |
| — | `Feature/Profile/ExperimentsTest.php` | 11 | Profil | — | Non porté | page Experiments abandonnée |
| [x] | `Feature/Profile/HelpPageTest.php` | 2 | Interface (profil) | 7 | À réécrire | `tests/Controller/Ui/Profile/HelpPageTest` |
| [x] | `Feature/Profile/MFATest.php` | 11 | Sécurité / Interface | 5, 7 | À réécrire | `tests/Controller/Ui/Profile/TwoFactorTest` |
| [x] | `Feature/Profile/ProfileTest.php` | 26 | Interface (profil) | 7 | À réécrire | `tests/Controller/Ui/Profile/ProfileTest`. Les tests des méthodes privées (langue, options de pagination) vérifient le rendu |
| [x] | `Feature/Profile/QuietModeTest.php` | 6 | Interface (profil) | 7 | À réécrire | `tests/Controller/Ui/Profile/QuietModeTest` |
| [x] | `Feature/Profile/SessionTest.php` | 6 | Sécurité / Interface | 5, 7 | À réécrire | `tests/Controller/Ui/Profile/SessionsTest`. Le test du pilote de session « file » devient le test de l'avertissement, toujours affiché |
| [x] | `Feature/Profile/YearInReviewTest.php` | 3 | Interface | 7 | À réécrire | `tests/Controller/Ui/Profile/YearInReviewTest` |
| [x] | `Feature/RemoteServers/Actions/CheckRemoteServerConnectionTest.php` | 3 | Contrôles de connexion | 2, 4 | À réécrire | `ConnectionCheckerTest`, `tests/Integration/Service/Connection/ConnectionCheckServiceTest` |
| [x] | `Feature/RemoteServers/Api/RemoteServersAPITest.php` | 20 | API | 6 | À réécrire | `tests/Api/RemoteServerApiTest` |
| [x] | `Feature/RemoteServers/Commands/VerifyConnectionToRemoteServersCommandTest.php` | 2 | Contrôles de connexion | 2, 4 | À réécrire | `tests/Integration/Service/Connection/ConnectionCheckServiceTest` |
| [x] | `Feature/RemoteServers/Livewire/CheckConnectionButtonTest.php` | 3 | Interface | 7 | À réécrire | `tests/Controller/Ui/RemoteServersTest` |
| [x] | `Feature/RemoteServers/Livewire/CreateRemoteServerFormTest.php` | 12 | Interface | 7 | À réécrire | `tests/Controller/Ui/RemoteServersTest` |
| [x] | `Feature/RemoteServers/Livewire/DeleteRemoteServerFormTest.php` | 3 | Interface | 7 | À réécrire | `tests/Controller/Ui/RemoteServersTest` |
| [x] | `Feature/RemoteServers/Livewire/UpdateRemoteServerFormTest.php` | 9 | Interface | 7 | À réécrire | `tests/Controller/Ui/RemoteServersTest` |
| [x] | `Feature/RemoteServers/Livewire/indexItemTest.php` | 3 | Interface | 7 | À réécrire | `tests/Controller/Ui/RemoteServersTest` |
| [x] | `Feature/RemoteServers/Pages/CreatePageTest.php` | 2 | Interface | 7 | À réécrire | `tests/Controller/Ui/RemoteServersTest` |
| [x] | `Feature/RemoteServers/Pages/EditPageTest.php` | 4 | Interface | 7 | À réécrire | `tests/Controller/Ui/RemoteServersTest` |
| [x] | `Feature/RemoteServers/Pages/IndexPageTest.php` | 2 | Interface | 7 | À réécrire | `tests/Controller/Ui/RemoteServersTest` |
| [x] | `Feature/Scripts/Livewire/CreateFormTest.php` | 7 | Interface | 7 | À réécrire | `tests/Controller/Ui/ScriptsTest` |
| [x] | `Feature/Scripts/Livewire/DeleteTest.php` | 3 | Interface | 7 | À réécrire | `tests/Controller/Ui/ScriptsTest` |
| [x] | `Feature/Scripts/Pages/CreatePageTest.php` | 2 | Interface | 7 | À réécrire | `tests/Controller/Ui/ScriptsTest` |
| [x] | `Feature/Scripts/Pages/IndexPageTest.php` | 2 | Interface | 7 | À réécrire | `tests/Controller/Ui/ScriptsTest` |
| [x] | `Feature/Services/RemoveSSHKeyServiceTest.php` | 2 | Moteur (SSH) | 2 | À réécrire | retrait de la clé : `Remote/RemoteCommandsTest`. Message et mails : `tests/Integration/MessageHandler/RemoveRemoteServerHandlerTest` |
| [x] | `Feature/Tags/Api/TagAPITest.php` | 16 | API | 6 | À réécrire | `tests/Api/TagApiTest` |
| [x] | `Feature/Tags/Livewire/CreateFormTest.php` | 4 | Interface | 7 | À réécrire | `tests/Controller/Ui/TagsTest` |
| [x] | `Feature/Tags/Livewire/DeleteTest.php` | 3 | Interface | 7 | À réécrire | `tests/Controller/Ui/TagsTest` |
| [x] | `Feature/Tags/Livewire/UpdateFormTest.php` | 5 | Interface | 7 | À réécrire | `tests/Controller/Ui/TagsTest` |
| [x] | `Feature/Tags/Pages/CreatePageTest.php` | 2 | Interface | 7 | À réécrire | `tests/Controller/Ui/TagsTest` |
| [x] | `Feature/Tags/Pages/EditPageTest.php` | 3 | Interface | 7 | À réécrire | `tests/Controller/Ui/TagsTest` |
| [x] | `Feature/Tags/Pages/IndexPageTest.php` | 2 | Interface | 7 | À réécrire | `tests/Controller/Ui/TagsTest` |
| [x] | `Unit/Jobs/SendTelegramNotificationJobTest.php` | 2 | Notifications | 4 | À réécrire | message `SendBackupTaskNotification` : `tests/Integration/Notification/BackupTaskNotifierTest`, envoi : `tests/Integration/Notification/NotificationStreamSenderTest` |
| [x] | `Unit/Models/ApiUsageTest.php` | 9 | Domaine | 1 | À réécrire | Appels des 30 derniers jours, au total et par méthode, jours sans appel, aucune méthode sans appel, 29 février : `Integration/Service/StatisticsServiceTest`. Appels de l'utilisateur seulement : `Controller/Ui/StatisticsTest` |
| [x] | `Unit/Models/BackupDestinationTest.php` | 33 | Domaine | 1 | À réécrire | Client S3 (AWS, S3 compatible, DigitalOcean Spaces), région par défaut, adressage du bucket : `DefaultDestinationFactoryTest`. Types S3 : `Model/DestinationSettingsTest`. Libellé du type : `Unit/Entity/BackupDestinationTest`, `Api/BackupDestinationApiTest`. Contrôle lancé, statuts « checking », « reachable » et « unreachable », destination locale non contrôlée : `Controller/Ui/BackupDestinationsTest`, `Integration/Service/Connection/ConnectionCheckServiceTest`. Non portés : `isReachable()`, `isChecking()`, `isLocalConnection()` et les autres accesseurs de statut, remplacés par les constantes ; l'exception de `getS3Client()` pour une destination qui n'est pas S3, car la fabrique choisit la destination d'après le type et ne crée un client S3 que pour un type S3 (`testItRefusesAnUnknownType`) |
| [x] | `Unit/Models/BackupTaskLogTest.php` | 3 | Domaine | 1 | À réécrire | Journaux terminés : `Integration/Repository/RepositoryScopesTest`, `Api/AccountApiTest`. Dates de fin et de réussite : `Integration/Service/Backup/BackupRunnerServiceTest` (`setFinishedTime()` et `setSuccessfulTime()` deviennent les setters de l'entité) |
| [x] | `Unit/Models/BackupTaskTest.php` | 155 | Domaine / Planification | 1, 3 | À réécrire | Planning et lancement : `Unit/Service/Backup/BackupScheduleServiceTest`, `Integration/MessageHandler/RunDueBackupTasksHandlerTest`, `Integration/MessageHandler/RunBackupTaskHandlerTest`, `Integration/Repository/RepositoryScopesTest`, `Controller/TriggerRunWebhookControllerTest`. Notifications : `Integration/Notification/BackupTaskNotifierTest`, `Integration/Notification/NotificationStreamSenderTest`. Graphiques : `Integration/Service/DashboardServiceTest`, `Controller/Ui/StatisticsTest`, `Unit/Helper/FileSizeHelperTest`. Dates de l'utilisateur : `Unit/Helper/UserDateHelperTest`. Jeton de webhook, scripts, pause : `Integration/Entity/BackupTaskTest`, `Integration/Service/BackupTaskServiceTest`, `Controller/Ui/BackupTaskListTest`, `Api/BackupTaskApiTest`. Non portés : les accesseurs Eloquent (`isReady()`, `isDaily()`, `isFilesType()`, `hasEmailNotification()`, `hasPrescript()`, `listOfAttachedTagLabels()`...), remplacés par les getters Doctrine et les constantes, dont les usages sont testés ailleurs ; « pas de notification sans journal », car le notifier reçoit toujours le journal de la sauvegarde. Écarts déjà notés au plan : jour fixe du mode hebdomadaire (étape 3), tailles moyennes en Mo et données limitées à l'utilisateur (Statistiques, étape 7) |
| [x] | `Unit/Models/NotificationStreamTest.php` | 29 | Domaine / Notifications | 1, 4 | À réécrire | Libellé et icône de chaque type, icône par défaut : `Unit/Helper/NotificationStreamHelperTest`. Préférences d'envoi : `Unit/Entity/NotificationStreamTest`. Non portés : `isEmail()`, `isDiscord()`, `isSlack()`, `isTeams()`, `isPushover()` et `isTelegram()`, remplacés par les constantes de type de l'entité |
| [x] | `Unit/Models/PersonalAccessTokenTest.php` | 5 | Domaine / Sécurité | 1, 5 | À réécrire | Jetons qui expirent dans les trois jours et jetons à prévenir : `Integration/Repository/RepositoryScopesTest`. Jeton mobile : `Api/DeviceTokenApiTest` ; un jeton créé depuis le profil n'est pas mobile : `Controller/Ui/Profile/ApiTokenTest` |
| [x] | `Unit/Models/RemoteServerTest.php` | 37 | Domaine | 1 | À réécrire | Connexion et statut : `Controller/Ui/RemoteServersTest` (dernière connexion, contrôle lancé, suppression demandée), `Integration/Service/Connection/ConnectionCheckServiceTest`, `Integration/Service/Backup/BackupRunnerServiceTest` (serveur passé en ligne, ou qui le reste). Suppression et clé SSH : `Integration/MessageHandler/RemoveRemoteServerHandlerTest`. Mot de passe de base chiffré et déchiffré : `Api/RemoteServerApiTest`, `Integration/Service/Backup/BackupRequestFactoryTest`, `Integration/Entity/EncryptedColumnsTest`. Nom d'utilisateur de base sans espaces : `Unit/Entity/RemoteServerTest`. Non portés : `isOnline()`, `isOffline()`, `isChecking()` et `isUnknown()`, remplacés par les constantes de statut ; les mots de passe vides ou en clair, que Laravel n'écrivait jamais et que le type Doctrine chiffré ne peut pas produire |
| [x] | `Unit/Models/ScriptTest.php` | 8 | Domaine | 1 | À réécrire | Scripts avant et après la sauvegarde : `Integration/Entity/BackupTaskTest` (les scopes `prebackupScripts()` et `postbackupScripts()` servaient à séparer les scripts d'une tâche). Script réussi ou échoué : `Integration/Service/Backup/TaskLogObserverTest`, `Integration/Service/Backup/BackupRunnerServiceTest`. Non porté : l'enchaînement des scopes, qui teste le constructeur de requêtes d'Eloquent |
| [x] | `Unit/Models/UserConnectionTest.php` | 6 | Domaine / Sécurité | 1, 5 | À réécrire | Non portés : `isGitHub()`, `isGitLab()` et `isBitbucket()`, que l'application Laravel n'appelait pas. Le fournisseur se compare à son nom, testé par `Controller/Ui/Profile/ConnectionsTest` |
| [ ] | `Unit/Models/UserDismissalTest.php` | 5 | Nouveautés | après | Reporté | sert au bandeau des nouveautés |
| [x] | `Unit/Models/UserSuspensionTest.php` | 1 | Domaine / Sécurité | 1, 5 | À réécrire | `tests/Integration/Repository/RepositoryScopesTest` |
| [x] | `Unit/Models/UserTest.php` | 38 | Domaine / Sécurité | 1, 5 | À réécrire | Gravatar, prénom, nom, mode silencieux : `Unit/Entity/UserTest`. Administrateur : `Unit/Security/AdminVoterTest`. Journaux terminés et du jour : `Api/AccountApiTest`. Utilisateurs abonnés au résumé, en mode silencieux, codes de secours de plus d'un an (et pas d'un an tout juste), période qui passe par le 29 février, suspension en cours, expirée et passée : `Integration/Repository/RepositoryScopesTest`. Données du résumé hebdomadaire : `Integration/Command/SendSummaryEmailsCommandTest`. Fin du mode silencieux : `Integration/Command/AccountCommandsTest`, `Controller/Ui/Profile/QuietModeTest`. Jeton mobile : `Api/DeviceTokenApiTest`. Codes de secours restants et utilisés : `Integration/Security/TwoFactorAuthenticationsTest`. Non portés : la taille Gravatar décimale, car le paramètre est typé `int` ; l'enchaînement et la pagination du scope des résumés, qui testent le constructeur de requêtes d'Eloquent |
| [x] | `Unit/Rules/UniqueScheduledTimePerRemoteServerTest.php` | 6 | Planification | 3 | À réécrire | `Integration/Validator/UniqueRunTimePerServerValidatorTest`, `Unit/Service/Backup/BackupScheduleServiceTest` |
| [x] | `Unit/Services/Backup/Adapters/SFTPAdapterTest.php` | 11 | Moteur | 2 | À réécrire | `tests/Integration/BackupEngine/KeySshConnectorTest` (adaptateur sur phpseclib, testé sur les services Docker) |
| [x] | `Unit/Services/Backup/BackupConstantsTest.php` | 4 | Moteur | 2 | À réécrire | `EngineSettingsTest` |
| [x] | `Unit/Services/Backup/BackupTest.php` | 33 | Moteur | 2 | À réécrire | `Remote/RemoteCommandsTest`, `BackupEngineTest` |
| [x] | `Unit/Services/Backup/Destinations/Contracts/BackupDestinationInterfaceTest.php` | 5 | Moteur | 2 | À réécrire | interface `Destination`, implémentée par les trois destinations testées |
| [x] | `Unit/Services/Backup/Destinations/LocalTest.php` | 11 | Moteur | 2 | À réécrire | `Destination/LocalDestinationTest` |
| [x] | `Unit/Services/Backup/Destinations/S3Test.php` | 13 | Moteur | 2 | À réécrire | `Destination/S3DestinationTest` |
| [x] | `Unit/Services/Backup/Destinations/SftpTest.php` | 16 | Moteur | 2 | À réécrire | `Destination/SftpDestinationTest` |
| [x] | `Unit/Services/Backup/Tasks/AbstractBackupTaskTest.php` | 12 | Moteur | 2 | À réécrire | `BackupEngineTest`, `Remote/RemoteCommandsTest`, `tests/Integration/Service/Backup/BackupRunnerServiceTest` |
| [x] | `Unit/Services/Backup/Tasks/DatabaseBackupTaskTest.php` | 13 | Moteur | 2 | À réécrire | `BackupEngineTest`, `tests/Integration/BackupEngine/BackupEngineIntegrationTest` |
| [x] | `Unit/Services/Backup/Tasks/FileBackupTaskTest.php` | 8 | Moteur | 2 | À réécrire | `BackupEngineTest`, `tests/Integration/BackupEngine/BackupEngineIntegrationTest` |
| [x] | `Unit/Services/Backup/Traits/BackupHelpersTest.php` | 9 | Moteur | 2 | À réécrire | `Destination/*Test` (relances). Plus de fichier temporaire : la destination SFTP envoie par morceaux |
| [x] | `Unit/Services/GreetingTest.php` | 9 | Interface | 7 | À réécrire | GreetingServiceTest |
| [x] | `Unit/Services/YearInReviewTest.php` | 4 | Interface | 7 | À réécrire | `tests/Unit/Service/VanguardServiceTest` |

## Fichiers d'aide aux tests

Ces fichiers ne contiennent pas de tests mais servent aux tests du moteur. Ils sont à recréer selon les besoins des nouveaux tests :

- `Rules/Helpers/RuleValidators/UniqueScheduledTimePerRemoteServerRuleValidator.php`
- `Unit/Services/Backup/BackupTestClass.php`
- `Unit/Services/Backup/Tasks/Helpers/DBBackupTaskTestClass.php`
- `Unit/Services/Backup/Tasks/Helpers/FileBackupTaskTestClass.php`
- `Unit/Services/Backup/Traits/BackupHelpersTestClass.php`
- `Pest.php`, `TestCase.php` : configuration, dont le garde-fou qui interdit de lancer les tests sur la base de développement (à reproduire)
