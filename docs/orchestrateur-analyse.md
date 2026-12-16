# Orchestrateur de tâches : analyse pour Vanguard

> **Date :** 2026-12-16. Code analysé : `docs/component/Scheduler/` (8 fichiers, ~560 lignes).
> Comportement de Symfony Scheduler vérifié dans le code source de la branche 7.4 (`RecurringMessage`, `Schedule`, `MessageGenerator`, triggers).
> Étude liée : [migration-symfony.md](migration-symfony.md).

**Décision du 2026-12-16 : cet orchestrateur n'est pas repris dans Vanguard.** Vanguard n'a besoin que de lancer ses sauvegardes à l'heure. Un schedule Symfony statique qui lit `backup_tasks` chaque minute suffit, sans `CronTask` ni écouteur de synchronisation (étape 3 de [migration-symfony-todo.md](migration-symfony-todo.md)). Cette analyse reste valable pour l'application qui utilise l'orchestrateur.

## Verdict

|                                     |                                                                                                                                                       |
| ----------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Le principe convient-il ?**       | **Oui.** Les plannings sont dynamiques, rechargés sans redémarrage, et la détection des changements est fiable.                                        |
| **Réutilisable tel quel ?**         | **Non.** C'est du code d'application, lié au domaine « BigData / ETL » de l'autre projet. Il a aussi trois défauts bloquants.                          |
| **Ce qu'il faut faire**             | L'extraire dans un **bundle** (package Composer) : un cœur générique, plus des points d'extension pour ce qui est propre à chaque application.         |
| **Effort**                          | **4 à 6 jours**, autre application comprise. Les deux projets en profitent.                                                                            |

## Fonctionnement

```text
OrchestratorProvider (#[AsSchedule('OrchestratorProvider')])
  └─ getSchedule()
       ├─ ScheduleService::createSchedule()
       │     └─ RecurringMessage Orchestrator, fréquence = paramètre orchestrator.frequency
       └─ ScheduleService::refreshCronTasks()
             └─ un RecurringMessage par CronTask (enabled, non paused, mode AUTO)
                  message = new <CronTask.messageClassName>(<CronTask.id>), en pratique CronJob

À chaque passage d'Orchestrator :
  OrchestratorHandler → refreshCronTasks()
     ├─ reconstruit les RecurringMessage à partir de la base
     ├─ compare leurs identifiants à ceux du Schedule en mémoire
     └─ Schedule::remove() / add() → le Scheduler recalcule ses échéances

À chaque échéance d'une CronTask :
  CronJobHandler → CronJobService::consume(CronJob)
     ├─ type API   → dispatch EventBigDataMessage (plateforme BigData)
     └─ type QUEUE → instancie config.messageClassName par réflexion,
                     enrichit le message JSON (related_task, parent_job_id, user, big_data_job),
                     puis dispatch sur le bus
```

L'entité `CronTask` (non fournie) porte, d'après l'usage : `id` (chaîne), `messageClassName`, `frequency` (`every:<intervalle>` ou expression cron), `timezone`, `enabled`, `paused`, `mode` (AUTO ou manuel), `type` (API ou QUEUE), `config` (JSON) et `relatedCronTask`.

## Ce qui est bien fait

1. **Détection des changements fiable.** L'identifiant d'un `RecurringMessage` est un hash du message sérialisé (donc de l'id de la `CronTask` et de sa classe), du trigger (expression cron ou intervalle) et du fuseau horaire. Une modification de cron, de fuseau ou de cible change l'identifiant : l'ancienne entrée est retirée et la nouvelle ajoutée. Une tâche désactivée, mise en pause ou supprimée sort de la requête et est retirée.
2. **Rechargement sans redémarrage.** `Schedule::add()` et `remove()` marquent le Schedule « à redémarrer ». Au tour suivant, le `MessageGenerator` reconstruit sa file d'échéances. Ça fonctionne parce que le handler d'un message du Scheduler tourne dans le même processus que le Scheduler, et que `ScheduleService` est un service partagé.
3. **Le Scheduler n'est pas bloqué.** `consume()` ne fait qu'envoyer un message sur le bus. Le travail long tourne dans un autre worker si le message est routé vers un transport asynchrone.
4. **Pause vérifiée deux fois.** `consume()` revérifie `paused` et `enabled` au moment de l'exécution. Une tâche mise en pause juste avant son échéance ne part pas, même si le planning n'a pas encore été rafraîchi.
5. **Mode forcé et mode manuel.** Une tâche en mode manuel n'est jamais planifiée. `forceMode` permet de la lancer à la demande, ce qui correspond au « Lancer maintenant » de Vanguard.
6. **Entités à jour dans le worker.** Doctrine vide l'EntityManager après chaque message traité par un worker Messenger : `findBy()` relit donc bien les `CronTask` modifiées depuis l'interface.

## Défauts

### Bloquants pour une réutilisation

| # | Fichier | Défaut | Conséquence | Correction |
| - | ------- | ------ | ----------- | ---------- |
| 1 | `CronJobService` | Dépend du domaine de l'autre application : `BigDataJobService`, `EventBigDataMessage`, `EtlJobType`, `JobOrigin`, `User`. `updateMessageToDispatch()` appelle toujours `getBigDataJob()` et, en mode forcé, crée un `BigDataJob` vide. | Impossible à installer dans Vanguard sans embarquer le domaine BigData. | Un service `CronTaskDispatcherInterface` par type (services taggés) et un événement `CronJobDispatchingEvent` pour enrichir le message. La partie BigData reste dans l'autre application, comme listener et dispatcher du type API. |
| 2 | `CronJobService::consume()` | `getCronTask()` peut renvoyer `null` (tâche supprimée entre le rafraîchissement et l'échéance) : `$cronTask->getType()` provoque alors une erreur fatale. | Erreur dans le worker du Scheduler à chaque suppression de tâche. | `if ($cronTask === null) { log; return; }` |
| 3 | `ScheduleService::createSchedule()` | `$this->parameterBag->get('orchestrator.frequency') ?? '0 * * * *'` : `get()` lève une exception quand le paramètre n'existe pas, donc la valeur par défaut n'est jamais utilisée. | Le Scheduler ne démarre pas si le paramètre est absent. | `$this->parameterBag->has(...) ? ... : ...`, ou un paramètre de bundle avec une valeur par défaut. |

### Importants

| # | Fichier | Défaut | Correction |
| - | ------- | ------ | ---------- |
| 4 | `ScheduleService` | Schedule sans `stateful()` : les échéances tombées pendant un arrêt du worker (déploiement, plantage, redémarrage par `--time-limit`) sont perdues. | `->stateful($cache)` avec un cache persistant (Redis ou base) |
| 5 | `ScheduleService` | Schedule sans `lock()` : deux consommateurs de `scheduler_OrchestratorProvider` déclenchent chaque tâche deux fois. | `->lock($lockFactory->createLock('orchestrator'))`, ou n'avoir qu'un seul consommateur, documenté |
| 6 | `CronJobService::sendToQueue()` | Contrat implicite : la classe du message est instanciée par réflexion avec 3 ou 2 arguments selon son nombre de **paramètres obligatoires**, puis doit avoir `getMessage()` / `setMessage()` avec une chaîne JSON. Une classe qui ne respecte pas ce contrat provoque une erreur, seulement journalisée. `QueueJobMessage` lui-même ne respecte pas ce contrat (un seul paramètre). | Une interface `CronTaskMessageInterface` avec une méthode statique de fabrication (`fromCronTask(string $payload, string $cronTaskId, bool $force)`), vérifiée à l'enregistrement de la `CronTask`. |
| 7 | `CronJobService::sendTo*()` | Les erreurs de dispatch sont attrapées puis seulement journalisées : pas de nouvel essai, pas d'alerte. | Relancer l'exception (le message `CronJob` part alors dans le transport d'échec) ou émettre un événement d'échec. |
| 8 | `ScheduleService::refreshCronTasks()` | Fuseau par défaut `Europe/Paris` en dur. | Paramètre de bundle. |
| 9 | `OrchestratorHandler` | Un échec du rafraîchissement est journalisé en `debug`. | Niveau `error`. |

### Mineurs

- `CronJob` : faute de frappe `crontTaskId` / `getCrontTaskId()`. Le message est modifiable (setters) : un message Messenger devrait être immuable (`readonly`, valeurs au constructeur).
- `QueueJobMessage` : contenu en `mixed`, sans handler connu. À supprimer, ou à typer en chaîne JSON.
- `OrchestratorProvider::getSchedule()` appelle deux fois `getSchedule()`. Le nom `'OrchestratorProvider'` donne un transport `scheduler_OrchestratorProvider` : un nom court (`orchestrator`) est plus lisible.
- `CronJobHandler` : un `ScheduleService` resté en commentaire.
- `CronJobService` : `ConsumerStopSignalChecker` est injecté mais seulement exposé par un getter.
- `StringHelper::startsWith()` : `str_starts_with()` natif depuis PHP 8.
- `ScheduleService::addCronTask()` / `removeCronTask()` appellent `refreshCronTasks()` seulement si le Schedule existe en mémoire. Ce n'est le cas que dans le worker du Scheduler. Depuis l'interface web (autre processus), la prise en compte attend le passage suivant d'`Orchestrator`. C'est le comportement voulu, mais il mérite un commentaire.

## Découpage proposé en bundle

| Dans le bundle (générique)                                                   | Dans chaque application                                                   |
| ---------------------------------------------------------------------------- | ------------------------------------------------------------------------- |
| Entité `CronTask` (mapped superclass ou entité configurable)                  | Le choix de la table, si besoin                                           |
| `ScheduleService`, `OrchestratorProvider`, messages `Orchestrator` et `CronJob` | Le paramètre `frequency`, le fuseau par défaut                            |
| `CronJobHandler` et un dispatcher QUEUE générique                             | Les messages métier (`RunBackupTaskMessage`, messages ETL…)               |
| `CronTaskDispatcherInterface` (un service taggé par type)                     | Le dispatcher API / BigData (autre application)                           |
| `CronJobDispatchingEvent` (enrichissement du message)                         | L'ajout de `parent_job_id`, `big_data_job`, `user` (autre application)    |
| `CronTaskMessageInterface`                                                    | Son implémentation dans chaque message                                    |
| `stateful()`, `lock()`, gestion d'une `CronTask` absente, alertes d'échec     |                                                                           |

## Intégration dans Vanguard

Voir [migration-symfony.md, Planification avec l'orchestrateur](migration-symfony.md#planification-avec-lorchestrateur). En résumé :

- une `CronTask` de type QUEUE par `BackupTask`, synchronisée par un listener Doctrine, avec le fuseau `UTC` ;
- `orchestrator.frequency: 'every:1 minute'` ;
- `RunBackupTaskMessage` routé sur un transport `backups`, avec un verrou par tâche dans son handler ;
- un seul consommateur du schedule, tant que `lock()` n'est pas ajouté ;
- en attendant l'extraction en bundle : le lancement manuel envoie directement `RunBackupTaskMessage`, sans passer par le mode forcé, qui crée un `BigDataJob`.

## Éléments non fournis

L'analyse a été faite sans eux. Ils ne changent pas le verdict, mais ils sont à relire pendant l'extraction :

- l'entité `CronTask`, son repository et les enums `CronTaskType` et `CronTaskModeType` ;
- `config/packages/messenger.yaml` (routing des messages produits par le type QUEUE, transport d'échec) ;
- `ArrayQueueConfigTransformer` (format de `config`) ;
- `ConsumerStopSignalChecker`.
