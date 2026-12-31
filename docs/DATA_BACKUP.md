# Sauvegarde des données du plugin : désinstallation et mises à jour

*[English version](DATA_BACKUP.en.md)*

Le plugin protège ses données à deux moments où elles peuvent se perdre sans retour possible :
une désinstallation faite par erreur, et une migration qui échoue à mi-chemin (MariaDB et MySQL
n'annulent pas une modification de structure).

Ce dispositif **ne remplace pas la sauvegarde de la base de GLPI**, qui reste indispensable.

## Avant la désinstallation : export dans un fichier

À la désinstallation, avant tout effacement, le plugin écrit ses données dans un fichier :

```
files/_plugins/grcmanager/backups/grcmanager-<version>-<date>-<heure>-<suffixe>.jsonl.gz
```

- **Contenu** : toutes les tables `glpi_plugin_grcmanager_*`, et les lignes du plugin que la
  désinstallation efface dans les tables de GLPI : réglages du plugin (`glpi_configs`), droits des
  profils, notes, recherches enregistrées, liens vers les documents et les tickets, suivis,
  solutions, historique et règles des incidents de sécurité.
- **Format** : JSON Lines compressé par gzip, une ligne par enregistrement, écrit au fil de l'eau.
  Une dernière ligne marque la fin du fichier : un fichier tronqué est refusé à la restauration.
- **Secrets** : les valeurs sont recopiées telles qu'elles sont en base. Les secrets chiffrés par la
  clé de GLPI (jetons et mots de passe des connecteurs) **restent chiffrés** dans le fichier ; ils
  ne se relisent qu'avec la même clé (`config/glpicrypt.key`). Sauvegardez cette clé avec la base.
- **Refus** : si le fichier ne peut pas être écrit en entier (disque plein, dossier non accessible
  en écriture), la désinstallation est **refusée** avec un message, et rien n'est effacé.
- **Pas dans le fichier** : les données de travail du canal d'alerte anonyme (tables vides dans le
  fichier et dans la copie avant migration), les documents eux-mêmes (fichiers joints), les modèles de notification
  (recréés à la réinstallation, les modifications faites à la main sont perdues) et les tâches
  automatiques (recréées avec leurs réglages par défaut).

L'export peut aussi être fait à tout moment, plugin activé :

```bash
php bin/console plugins:grcmanager:backup:export
php bin/console plugins:grcmanager:backup:export --dir=/chemin/vers/un/dossier
```

L'en-tête du fichier porte la **version des données** exportées (`data_version`) et la version du
plugin qui l'a écrit (`plugin_version`). Elles diffèrent si les fichiers du plugin ont été remplacés
sans lancer la mise à jour ; la version des données est vide si la dernière migration a échoué
(schéma à moitié migré). Le nom du fichier porte la version du plugin.

### Lister les sauvegardes

```bash
php bin/console plugins:grcmanager:backup:list
```

La commande n'écrit rien. Elle affiche la version des données installées, puis les fichiers d'export
du dossier des sauvegardes et la copie des tables faite avant la dernière migration, avec deux
colonnes : **Version des données** (version des données sauvegardées) et **Avant la mise à jour
vers** (version cible de la migration, pour la copie). GLPI inscrit la nouvelle version du plugin
dès que ses fichiers changent, avant la migration : le plugin garde donc lui-même la version de ses
données (réglage `data_version` du contexte réservé `plugin:grcmanager:backup`, noté à la fin de
chaque installation, après une restauration et après un retour arrière, retiré à la désinstallation).

### Restaurer après réinstallation

1. Réinstaller **la même version** du plugin, puis l'activer.
2. Simuler la restauration : rien n'est écrit, le tableau montre ce qui serait fait.

   ```bash
   php bin/console plugins:grcmanager:backup:restore files/_plugins/grcmanager/backups/<fichier>.jsonl.gz
   ```

3. Si la simulation ne signale aucun problème bloquant, restaurer :

   ```bash
   php bin/console plugins:grcmanager:backup:restore files/_plugins/grcmanager/backups/<fichier>.jsonl.gz --apply
   ```

L'écriture se fait dans une transaction : tout ou rien. Chaque table du plugin reprend le contenu du
fichier ; les journaux gardés par la désinstallation (journal d'audit des incidents, empreintes des
preuves) ne reçoivent que les lignes absentes. Dans les tables de GLPI, les réglages, droits et
règles du plugin sont remplacés ; notes, liens, suivis et historique sont ajoutés s'ils manquent.
Une ligne dont l'identifiant est déjà pris par une autre donnée est ignorée et comptée dans la
colonne « Déjà présentes ou identifiant pris ».

Un fichier dont la version des données diffère de la version installée (ou est inconnue) est
refusé ; pour un fichier écrit avant la version 2.121.0, sans version des données, c'est la version
du plugin qui l'a écrit qui compte. Dans ce cas : installez la version du fichier, restaurez, puis mettez à
jour le plugin (les migrations transforment alors les données). L'option
`--allow-version-mismatch` force la restauration ; les colonnes inconnues de la version installée
sont alors ignorées et signalées.

## Avant chaque migration : copie des tables

Au début de chaque installation ou mise à jour, si les tables du plugin existent déjà :

- la structure de chaque table (`SHOW CREATE TABLE`) est notée dans `grcbak__tables` ;
- le contenu de chaque table **non vide** est copié dans une table `grcbak_<nom>` de la même base,
  par le serveur de base de données (une table vide n'a pas besoin de copie : sa structure notée
  suffit, et cela évite des centaines de créations de tables, coûteuses) ;
- l'état de la copie est noté dans `grcbak__state` :

| État | Signification | Mise à jour suivante |
|---|---|---|
| `running` | migration en cours, ou **échouée** | la copie est **gardée telle quelle** : elle seule date d'avant l'échec |
| `done` | migration réussie | la copie est remplacée par une nouvelle |
| `rolledback` | tables remises dans l'état de la copie (retour arrière) | la copie est remplacée par une nouvelle (les données y sont identiques) |

Une seule copie existe donc à la fois. Elle est supprimée à la désinstallation, sauf après une
migration échouée (état `running`), où elle reste la seule image saine des données.

### Retour arrière, plugin activé

Si le plugin est encore activé, ou s'active de nouveau (`php bin/console plugin:activate grcmanager`),
la commande suivante remet les tables du plugin telles qu'elles étaient avant la migration :

```bash
# Simulation : tables remises, tables créées depuis la copie qui seraient supprimées
php bin/console plugins:grcmanager:backup:rollback
# Écriture
php bin/console plugins:grcmanager:backup:rollback --apply
```

Après le retour arrière, GLPI affiche le plugin « à mettre à jour » : relancez la mise à jour, ou
remettez les fichiers de la version d'origine. La version des données redevient celle d'avant la
migration : la mise à jour suivante part de cette version. Seules les tables du plugin reviennent en arrière ;
les lignes du plugin dans les tables de GLPI (réglages, notifications) ne sont pas concernées.

### Retour arrière en SQL, quand le plugin ne s'active plus

GLPI ne propose les commandes d'un plugin que s'il est activé. Après une migration échouée, faites
le retour arrière en SQL, **après une sauvegarde de la base**. Les ordres sont générés par des
requêtes, à écrire dans un fichier puis à relire avant de les lancer (exemple avec le client
`mysql` ou `mariadb`, options `-N -r -B` : sans en-tête ni échappement) :

1. Vérifier la copie :

   ```sql
   SELECT * FROM grcbak__state;
   ```

2. Ordres de suppression des tables créées depuis la copie :

   ```sql
   SELECT CONCAT('DROP TABLE `', t.table_name, '`;')
   FROM information_schema.tables t
   WHERE t.table_schema = DATABASE()
     AND t.table_name LIKE 'glpi\_plugin\_grcmanager\_%'
     AND NOT EXISTS (SELECT 1 FROM grcbak__tables b WHERE b.table_name = t.table_name);
   ```

3. Ordres qui remettent chaque table dans l'état de la copie (structure notée, puis contenu copié
   s'il y en a un) :

   ```sql
   SELECT CONCAT(
     'DROP TABLE IF EXISTS `', table_name, '`; CREATE TABLE ', definition, ';',
     IF(copied = 1,
        CONCAT(' INSERT INTO `', table_name, '` SELECT * FROM `grcbak_', SUBSTRING(table_name, 24), '`;'),
        '')
   )
   FROM grcbak__tables;
   ```

   Par exemple :

   ```bash
   mariadb -N -r -B glpi -e "<requête de l'étape 2>" >  retour-arriere.sql
   mariadb -N -r -B glpi -e "<requête de l'étape 3>" >> retour-arriere.sql
   # relire retour-arriere.sql, puis :
   mariadb glpi < retour-arriere.sql
   ```

4. Demander à GLPI de relancer la mise à jour du plugin (état 6, « à mettre à jour ») :

   ```sql
   UPDATE glpi_plugins SET state = 6 WHERE directory = 'grcmanager';
   ```

5. Remettre les fichiers de la version d'origine du plugin, ou corriger la cause de l'échec, puis
   relancer la mise à jour. La copie est gardée tant qu'une mise à jour n'a pas réussi.

## Données personnelles et conservation

Les fichiers d'export et les tables `grcbak_*` contiennent les mêmes données que le plugin :
**noms de personnes, incidents de sécurité, fuites de données, demandes d'exercice des droits,
signalements, résultats de formation**. Ils relèvent des mêmes règles que la base de GLPI :

- accès réservé aux administrateurs du serveur (le dossier `files/` n'est pas servi par le serveur
  web ; le fichier est créé avec les droits `0640`) ;
- inscription au registre des traitements au même titre que la base, et **durée de conservation**
  fixée par votre politique : le plugin ne supprime jamais un fichier d'export ; supprimez-les
  vous-même à l'échéance (par exemple après la réinstallation et la restauration réussies) ;
- les tables `grcbak_*` sont remplacées à chaque mise à jour réussie et supprimées à la
  désinstallation ; elles figurent aussi dans les sauvegardes de la base.

## Durées mesurées

Mesures de l'issue #1800 (GLPI 11.0.13, MariaDB 11.8, 372 tables, 154 234 lignes dont 50 000 risques
et 100 000 lignes d'historique) :

| Opération | Durée |
| --- | --- |
| Export complet (fichier de 1,1 Mo) | 1,3 s |
| Copie avant migration (213 tables non vides, 51 833 lignes) | 0,8 à 1,2 s |
| Mise à jour depuis la version publiée 2.119.0, copie comprise | 9 s (comme l'installation seule) |
| Simulation de restauration | 2 s |
| Restauration après réinstallation (154 179 lignes écrites) | 33 s |
| Retour arrière par la commande, simulation et écriture | 2 s |
| Retour arrière par la procédure SQL (6 701 ordres) | 2 s |

La copie se fait sur le serveur de base de données, sans passer par PHP ; sa durée dépend surtout du
temps de création d'une table par le serveur. Sur un disque lent (Docker Desktop sous Windows, une à
six secondes par `CREATE TABLE`), la première copie de 213 tables a pris environ 6 minutes, les
suivantes, qui réutilisent les tables de copie existantes, environ 34 secondes.
