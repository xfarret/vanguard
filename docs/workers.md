# Workers Messenger

> Remplace Horizon. Fait partie de l'étape 4 du [plan d'action](migration-symfony-todo.md).

Vanguard Symfony n'a pas de tableau de bord des files. Les sauvegardes, les mails, les notifications et les tâches planifiées passent par quatre transports, chacun consommé par ses propres workers.

## Transports

| Transport           | Contenu                                                                                          | Workers                       | Nouveaux essais          |
| ------------------- | ------------------------------------------------------------------------------------------------ | ----------------------------- | ------------------------ |
| `scheduler_backups` | choix des sauvegardes de chaque minute (`RunDueBackupTasks`)                                    | 1 (le schedule est verrouillé) | —                        |
| `scheduler_default` | tâches de maintenance (`#[AsCronTask]`), lancées dans le worker                                  | 1 (le schedule est verrouillé) | —                        |
| `backups`           | `RunBackupTask`                                                                                  | N, une sauvegarde par worker  | aucun                    |
| `async`             | mails, notifications, contrôles de connexion, suppression des serveurs                           | 1 ou 2                        | 3 (30 s, 2 min, 8 min)   |
| `failed`            | messages en échec après leurs essais (table Doctrine `messenger_messages`)                       | aucun                         | à la main                |

`debug:scheduler` liste les tâches planifiées et leur prochaine exécution.

## Lancer les workers en local

Les workers ne démarrent pas avec `symfony serve` : le jeu de données de développement a trois tâches « (Docker) » qui feraient de vraies sauvegardes chaque jour. Pour le jalon 1, lancer dans quatre terminaux, après `docker compose up -d --wait` :

```sh
symfony console messenger:consume scheduler_backups -vv
symfony console messenger:consume scheduler_default -vv
symfony console messenger:consume backups -vv
symfony console messenger:consume async -vv
```

Les mails arrivent dans Mailpit (`docker compose port mailer 8025`). Le hub Mercure tourne dans le conteneur `mercure`.

## En production

Un service systemd par worker, relancé à chaque arrêt. Chaque worker s'arrête de lui-même au bout d'une heure ou au-delà de sa limite de mémoire, pour libérer la mémoire et charger le nouveau code :

```ini
# /etc/systemd/system/vanguard-worker@.service
[Unit]
Description=Vanguard, worker Messenger %i
After=network-online.target postgresql.service redis-server.service

[Service]
User=www-data
WorkingDirectory=/var/www/vanguard-symfony/current
ExecStart=/usr/bin/php bin/console messenger:consume %i --time-limit=3600 --memory-limit=256M --env=prod
Restart=always
RestartSec=5

[Install]
WantedBy=multi-user.target
```

```sh
systemctl enable --now vanguard-worker@scheduler_backups vanguard-worker@scheduler_default vanguard-worker@async
```

Pour les sauvegardes, une unité par sauvegarde en parallèle, avec le même `ExecStart` sur le transport `backups` (`vanguard-backups@1`, `vanguard-backups@2`…). Ne pas ajouter `--limit=1` : chaque worker garde la clé SSH déchiffrée, que phpseclib met une quinzaine de secondes à déchiffrer. Une sauvegarde en cours n'est pas interrompue par `--time-limit` : la limite est vérifiée entre deux messages.

### Déploiement

Après la mise en place du nouveau code :

```sh
php bin/console messenger:stop-workers --env=prod
```

Chaque worker termine son message en cours, puis s'arrête. systemd le relance avec le nouveau code. Une sauvegarde en cours va donc jusqu'à son terme.

## Suivi

| Besoin                                    | Commande                                                     |
| ----------------------------------------- | ------------------------------------------------------------ |
| Messages en attente par transport         | `messenger:stats`                                            |
| Messages en échec                         | `messenger:failed:show`, puis `messenger:failed:retry` ou `messenger:failed:remove` |
| Prochaines exécutions planifiées          | `debug:scheduler`                                            |
| Journal des workers                       | `journalctl -u 'vanguard-*'`                                 |

Deux alertes passent par le journal, donc par Sentry :

- un message qui part dans le transport `failed` est journalisé en critique (`App\EventListener\FailedMessageListener`) ;
- `app:backup:check-overdue`, chaque heure, journalise en erreur chaque tâche sans sauvegarde réussie depuis sa dernière exécution prévue. Une sauvegarde partie à l'heure a jusqu'à `BACKUP_JOB_TIMEOUT` plus 5 minutes pour réussir.

Ce contrôle tourne dans le worker `scheduler_default` : il ne signale pas l'arrêt de ce worker. Un arrêt des workers des schedules se voit dans `systemctl status` et dans `journalctl`.
