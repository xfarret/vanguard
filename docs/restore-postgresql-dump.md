# Restaurer un dump PostgreSQL

Cette procédure restaure une sauvegarde de base PostgreSQL faite par Vanguard.

## Ce que produit Vanguard

|                           |                                                                                                                                                |
| ------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------- |
| **Commande**              | `pg_dump -Fc -b <base>` : format « custom » de PostgreSQL, compressé, avec les objets binaires (large objects)                                 |
| **Nom du fichier**        | `backup_<id de la tâche>_<AAAAMMJJHHMMSS>.dump`, éventuellement précédé du préfixe défini sur la tâche                                         |
| **Signature**             | le fichier commence par `PGDMP` (sauf s'il est chiffré, voir l'étape 2)                                                                        |
| **Anciennes sauvegardes** | les fichiers `.sql` créés avant le passage au format custom sont du SQL brut : voir [Anciennes sauvegardes `.sql`](#anciennes-sauvegardes-sql) |

Un fichier `.dump` **ne se lit pas avec `psql`**. Il se restaure avec `pg_restore`.

## Prérequis

- **Version de `pg_restore`** : elle doit être **supérieure ou égale** à celle du `pg_dump` qui a créé le fichier (17.7 sur le VPS Pricing). Pour vérifier : `pg_restore --version`.
- **Rôle PostgreSQL** : un rôle qui peut créer la base cible, ou qui possède les objets à remplacer.
- **Espace disque** : de la place pour le fichier `.dump` et pour la base restaurée, qui est nettement plus grosse que le dump compressé.

## 1. Récupérer le fichier

### Depuis une destination S3 (Garage, AWS…)

Avec l'AWS CLI. Pour Garage, il faut indiquer l'endpoint et la région :

```sh
export AWS_ACCESS_KEY_ID=<clé d'accès>
export AWS_SECRET_ACCESS_KEY=<clé secrète>

# Lister les sauvegardes de la tâche
aws s3 ls s3://<bucket>/<répertoire>/ \
  --endpoint-url http://<hôte>:3900 --region garage

# Télécharger celle à restaurer
aws s3 cp s3://<bucket>/<répertoire>/backup_541_20261216144352.dump . \
  --endpoint-url http://<hôte>:3900 --region garage
```

### Depuis une destination SFTP

```sh
scp -P <port> <utilisateur>@<hôte>:<répertoire de base>/<store path>/backup_541_20261216144352.dump .
```

### Depuis une destination locale

Copier le fichier depuis le répertoire de la destination.

## 2. Déchiffrer le fichier (seulement si le chiffrement est activé sur la tâche)

Un fichier chiffré ne commence pas par `PGDMP`. Pour vérifier :

```sh
head -c 5 backup_541_20261216144352.dump; echo
# PGDMP → non chiffré, passer à l'étape 3
```

Vanguard chiffre en AES-256-CBC avec `openssl` et ajoute **16 octets en tête** du fichier. Il faut les retirer avant de déchiffrer, avec le mot de passe de chiffrement de la tâche :

```sh
tail -c +17 backup_541_20261216144352.dump \
  | openssl enc -d -aes-256-cbc -pbkdf2 -iter 100000 -nosalt -pass stdin \
  > backup_541_20261216144352.decrypted.dump
# Saisir le mot de passe puis Entrée

head -c 5 backup_541_20261216144352.decrypted.dump; echo   # doit afficher PGDMP
```

`-pass stdin` évite de laisser le mot de passe dans l'historique du shell.

## 3. Vérifier le dump

`pg_restore -l` lit la table des matières sans rien restaurer. Si le fichier est tronqué ou corrompu, la commande échoue.

```sh
pg_restore -l backup_541_20261216144352.dump | head -30
```

## 4. Restaurer

Les commandes ci-dessous utilisent ces variables :

```sh
export PGHOST=localhost
export PGPORT=5444
export PGUSER=<utilisateur>
# Le mot de passe est demandé, ou lu dans ~/.pgpass
DUMP=backup_541_20261216144352.dump
```

### Option A : dans une nouvelle base (recommandée)

Cette option ne touche pas à la base en service. On peut contrôler les données avant de basculer.

```sh
createdb pricing_restore
pg_restore -d pricing_restore --no-owner --no-acl -j 4 "$DUMP"
```

- `-j 4` restaure en parallèle sur 4 processus. C'est beaucoup plus rapide sur une grosse base, et ce n'est possible qu'avec le format custom.
- `--no-owner --no-acl` attribue les objets à l'utilisateur qui restaure. Ces deux options évitent les erreurs quand les rôles d'origine n'existent pas sur le serveur cible. Retire-les pour garder les propriétaires et les droits d'origine (ces rôles doivent alors exister).

Une fois la base contrôlée, on peut la renommer à la place de l'ancienne. Aucune connexion ne doit être ouverte sur les deux bases :

```sh
psql -d postgres -c 'ALTER DATABASE pricing RENAME TO pricing_old;'
psql -d postgres -c 'ALTER DATABASE pricing_restore RENAME TO pricing;'
```

### Option B : par-dessus la base existante

**Attention :** les objets présents dans le dump sont supprimés puis recréés. Les données modifiées depuis la sauvegarde sont perdues.

```sh
pg_restore -d pricing --clean --if-exists --no-owner --no-acl -j 4 "$DUMP"
```

- `--clean --if-exists` supprime chaque objet avant de le recréer, sans erreur s'il n'existe pas.
- Les tables qui existent dans la base mais pas dans le dump sont conservées.

### Option C : recréer la base entièrement

`-C` recrée la base sous son nom d'origine, celui de la sauvegarde. Il faut donc se connecter à une autre base, ici `postgres` :

```sh
pg_restore -d postgres --clean --if-exists -C -j 4 "$DUMP"
```

## 5. Contrôler la restauration

```sh
psql -d pricing_restore -c '\dt+'            # tables et tailles
psql -d pricing_restore -c 'SELECT count(*) FROM <table importante>;'
```

`pg_restore` affiche un résumé `errors ignored on restore: N` en fin d'exécution s'il y a eu des erreurs. Les plus fréquentes :

| Erreur                                             | Cause                                                | Solution                                                          |
| -------------------------------------------------- | ---------------------------------------------------- | ----------------------------------------------------------------- |
| `unsupported version (1.16) in file header`        | `pg_restore` est plus ancien que `pg_dump`           | Installer le client PostgreSQL de la même version, ou plus récent |
| `role "xxx" does not exist`                        | Les rôles d'origine sont absents                     | Ajouter `--no-owner --no-acl`, ou créer les rôles                 |
| `extension "xxx" is not available`                 | L'extension n'est pas installée sur le serveur cible | Installer le paquet de l'extension, puis relancer                 |
| `input file does not appear to be a valid archive` | Fichier chiffré, tronqué ou au format `.sql`         | Voir l'étape 2, l'étape 3, ou la section ci-dessous               |

## Restaurer une partie seulement

Avec le format custom, on peut ne restaurer qu'une partie du dump.

```sh
# Une seule table, avec ses données
pg_restore -d pricing_restore --no-owner -t <table> "$DUMP"

# Uniquement le schéma, ou uniquement les données
pg_restore -d pricing_restore --no-owner --schema-only "$DUMP"
pg_restore -d pricing_restore --no-owner --data-only "$DUMP"

# Sélection fine : éditer la liste, puis restaurer uniquement les lignes gardées
pg_restore -l "$DUMP" > liste.txt
# Commenter les lignes inutiles avec ';'
pg_restore -d pricing_restore --no-owner -L liste.txt "$DUMP"
```

On peut aussi convertir le dump en SQL lisible sans rien restaurer :

```sh
pg_restore -f backup.sql "$DUMP"
```

## Anciennes sauvegardes `.sql`

Les sauvegardes faites avant le passage au format custom sont du SQL brut, généré avec `-c --if-exists`. Elles suppriment donc les objets avant de les recréer. On les restaure avec `psql` :

```sh
createdb pricing_restore
psql -d pricing_restore -v ON_ERROR_STOP=1 -f backup_541_20261216112303.sql
```
