# Plugin data backup: uninstallation and updates

*[Version française](DATA_BACKUP.md)*

The plugin protects its data at two moments where it could be lost for good: an uninstallation
made by mistake, and a migration that fails halfway (MariaDB and MySQL do not roll back a schema
change).

This **does not replace the backup of the GLPI database**, which remains essential.

## Before uninstalling: export to a file

When the plugin is uninstalled, before anything is deleted, it writes its data to a file:

```
files/_plugins/grcmanager/backups/grcmanager-<version>-<date>-<time>-<suffix>.jsonl.gz
```

- **Content**: every `glpi_plugin_grcmanager_*` table, and the plugin rows that the uninstallation
  deletes from GLPI tables: plugin settings (`glpi_configs`), profile rights, notes, saved searches,
  links to documents and tickets, followups, solutions, history and security incident rules.
- **Format**: gzip-compressed JSON Lines, one line per record, written as a stream. A last line
  marks the end of the file: a truncated file is refused by the restore.
- **Secrets**: values are copied as stored in the database. Secrets encrypted with the GLPI key
  (connector tokens and passwords) **stay encrypted** in the file; they can only be read with the
  same key (`config/glpicrypt.key`). Back up this key with the database.
- **Refusal**: if the file cannot be written entirely (disk full, folder not writable), the
  uninstallation is **refused** with a message, and nothing is deleted.
- **Not in the file**: the working data of the anonymous alert channel (empty tables in the file and
  in the copy made before a migration), the documents themselves (attached files), notification templates (created
  again on reinstall, manual changes are lost) and automatic actions (created again with their
  default settings).

The export can also be run at any time, with the plugin enabled:

```bash
php bin/console plugins:grcmanager:backup:export
php bin/console plugins:grcmanager:backup:export --dir=/path/to/a/folder
```

The file header carries the **version of the exported data** (`data_version`) and the version of
the plugin that wrote it (`plugin_version`). They differ when the plugin files were replaced without
running the update; the data version is empty when the last migration failed (half-migrated
schema). The file name carries the plugin version.

### List the backups

```bash
php bin/console plugins:grcmanager:backup:list
```

The command writes nothing. It shows the version of the installed data, then the export files of the
backup folder and the copy of the tables made before the last migration, with two columns: **Data
version** (version of the backed-up data) and **Before the update to** (target version of the
migration, for the copy). GLPI records the new plugin version as soon as its files change, before
the migration: the plugin therefore keeps the version of its data itself (`data_version` setting of
the reserved `plugin:grcmanager:backup` context, recorded at the end of every install, after a
restore and after a rollback, removed on uninstall).

### Restore after reinstalling

1. Reinstall **the same version** of the plugin, then enable it.
2. Simulate the restore: nothing is written, the table shows what would be done.

   ```bash
   php bin/console plugins:grcmanager:backup:restore files/_plugins/grcmanager/backups/<file>.jsonl.gz
   ```

3. If the simulation reports no blocking problem, restore:

   ```bash
   php bin/console plugins:grcmanager:backup:restore files/_plugins/grcmanager/backups/<file>.jsonl.gz --apply
   ```

Writing happens in one transaction: all or nothing. Each plugin table gets the content of the file;
the logs kept by the uninstallation (security incident audit log, evidence fingerprints) only get
the missing rows. In GLPI tables, the plugin settings, rights and rules are replaced; notes, links,
followups and history are added when missing. A row whose id is already used by other data is
skipped and counted in the "Already there or id taken" column.

A file whose data version differs from the installed version (or is unknown) is refused; for a
file written before version 2.121.0, without a data version, the version of the plugin that wrote
it counts. In that case: install the version of the file, restore, then update the
plugin (the migrations then transform the data). The `--allow-version-mismatch` option forces the
restore; columns unknown to the installed version are then ignored and reported.

## Before each migration: copy of the tables

At the start of each install or update, if the plugin tables already exist:

- the structure of each table (`SHOW CREATE TABLE`) is recorded in `grcbak__tables`;
- the content of each **non-empty** table is copied into a `grcbak_<name>` table of the same
  database, by the database server (an empty table needs no copy: its recorded structure is
  enough, which avoids hundreds of costly table creations);
- the state of the copy is kept in `grcbak__state`:

| State | Meaning | Next update |
|---|---|---|
| `running` | migration in progress, or **failed** | the copy is **kept unchanged**: only it predates the failure |
| `done` | migration succeeded | the copy is replaced by a new one |
| `rolledback` | tables put back as in the copy (rollback) | the copy is replaced by a new one (the data is identical) |

So there is only one copy at a time. It is removed on uninstall, except after a failed migration
(`running` state), where it remains the only sound image of the data.

### Rollback, plugin enabled

If the plugin is still enabled, or can be enabled again (`php bin/console plugin:activate grcmanager`),
the following command puts the plugin tables back as they were before the migration:

```bash
# Simulation: tables put back, tables created since the copy that would be dropped
php bin/console plugins:grcmanager:backup:rollback
# Write
php bin/console plugins:grcmanager:backup:rollback --apply
```

After the rollback, GLPI shows the plugin as "to update": run the update again, or put back the
files of the original version. The data version goes back to the one before the migration: the
next update starts from that version. Only the plugin tables are rolled back; the plugin rows in GLPI
tables (settings, notifications) are not.

### Rollback in SQL, when the plugin no longer enables

GLPI only offers the commands of an enabled plugin. After a failed migration, roll back in SQL,
**after backing up the database**. The statements are generated by queries, written to a file,
then read before running them (example with the `mysql` or `mariadb` client, options `-N -r -B`:
no header, no escaping):

1. Check the copy:

   ```sql
   SELECT * FROM grcbak__state;
   ```

2. Statements that drop the tables created since the copy:

   ```sql
   SELECT CONCAT('DROP TABLE `', t.table_name, '`;')
   FROM information_schema.tables t
   WHERE t.table_schema = DATABASE()
     AND t.table_name LIKE 'glpi\_plugin\_grcmanager\_%'
     AND NOT EXISTS (SELECT 1 FROM grcbak__tables b WHERE b.table_name = t.table_name);
   ```

3. Statements that put each table back as in the copy (recorded structure, then copied content if
   any):

   ```sql
   SELECT CONCAT(
     'DROP TABLE IF EXISTS `', table_name, '`; CREATE TABLE ', definition, ';',
     IF(copied = 1,
        CONCAT(' INSERT INTO `', table_name, '` SELECT * FROM `grcbak_', SUBSTRING(table_name, 24), '`;'),
        '')
   )
   FROM grcbak__tables;
   ```

   For example:

   ```bash
   mariadb -N -r -B glpi -e "<query of step 2>" >  rollback.sql
   mariadb -N -r -B glpi -e "<query of step 3>" >> rollback.sql
   # read rollback.sql, then:
   mariadb glpi < rollback.sql
   ```

4. Ask GLPI to run the plugin update again (state 6, "to update"):

   ```sql
   UPDATE glpi_plugins SET state = 6 WHERE directory = 'grcmanager';
   ```

5. Put back the files of the original plugin version, or fix the cause of the failure, then run the
   update again. The copy is kept as long as no update has succeeded.

## Personal data and retention

The export files and the `grcbak_*` tables hold the same data as the plugin: **names of people,
security incidents, data breaches, data subject requests, whistleblowing reports, training
results**. They follow the same rules as the GLPI database:

- access restricted to the server administrators (the `files/` folder is not served by the web
  server; the file is created with `0640` permissions);
- listed in the record of processing activities like the database, with a **retention period** set
  by your policy: the plugin never deletes an export file; delete them yourself when due (for
  example once the reinstall and restore have succeeded);
- the `grcbak_*` tables are replaced at each successful update and dropped on uninstall; they are
  also part of the database backups.

## Measured durations

Figures from issue #1800 (GLPI 11.0.13, MariaDB 11.8, 372 tables, 154,234 rows including 50,000
risks and 100,000 history lines):

| Operation | Duration |
| --- | --- |
| Full export (1.1 MB file) | 1.3 s |
| Copy before migration (213 non-empty tables, 51,833 rows) | 0.8 to 1.2 s |
| Update from the published 2.119.0, copy included | 9 s (same as the install alone) |
| Restore simulation | 2 s |
| Restore after reinstallation (154,179 rows written) | 33 s |
| Rollback with the command, simulation and write | 2 s |
| Rollback with the SQL procedure (6,701 statements) | 2 s |

The copy runs on the database server, without going through PHP; its duration mostly depends on how
long the server takes to create a table. On a slow disk (Docker Desktop on Windows, one to six
seconds per `CREATE TABLE`), the first copy of 213 tables took about 6 minutes, the next ones, which
reuse the existing copy tables, about 34 seconds.
