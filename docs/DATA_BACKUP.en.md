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
- **Not in the file**: the documents themselves (attached files), notification templates (created
  again on reinstall, manual changes are lost) and automatic actions (created again with their
  default settings).

The export can also be run at any time, with the plugin enabled:

```bash
php bin/console plugins:grcmanager:backup:export
php bin/console plugins:grcmanager:backup:export --dir=/path/to/a/folder
```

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
skipped and counted in the "Conflicts" column.

A file from another version is refused: install the version of the file, restore, then update the
plugin (the migrations then transform the data). The `--allow-version-mismatch` option forces the
restore; columns unknown to the installed version are then ignored and reported.

## Before each migration: copy of the tables

At the start of each install or update, if the plugin tables already exist, each one is copied
(structure and content) into a `grcbak_<name>` table of the same database. The state of the copy is
kept in `grcbak__state`:

| State | Meaning | Next update |
|---|---|---|
| `running` | migration in progress, or **failed** | the copy is **kept unchanged**: only it predates the failure |
| `done` | migration succeeded | the copy is replaced by a new one |

So there is only one copy at a time. It is removed on uninstall, except after a failed migration
(`running` state), where it remains the only sound image of the data.

### Rollback, plugin enabled

```bash
# Simulation: tables put back, tables created since the copy that would be dropped
php bin/console plugins:grcmanager:backup:rollback
# Write
php bin/console plugins:grcmanager:backup:rollback --apply
```

After the rollback, GLPI shows the plugin as "to update": run the update again, or put back the
files of the original version. Only the plugin tables are rolled back; the plugin rows in GLPI
tables (settings, notifications) are not.

### Rollback in SQL, when the plugin no longer enables

GLPI only offers the commands of an enabled plugin. After a failed migration, roll back in SQL,
**after backing up the database**:

1. Check the copy:

   ```sql
   SELECT * FROM grcbak__state;
   ```

2. Generate the statements that drop the tables created since the copy (read them before running them):

   ```sql
   SELECT CONCAT('DROP TABLE `', t.table_name, '`;')
   FROM information_schema.tables t
   WHERE t.table_schema = DATABASE()
     AND t.table_name LIKE 'glpi\_plugin\_grcmanager\_%'
     AND NOT EXISTS (
       SELECT 1 FROM information_schema.tables c
       WHERE c.table_schema = DATABASE()
         AND c.table_name = CONCAT('grcbak_', SUBSTRING(t.table_name, 24))
     );
   ```

3. Generate the statements that put each table back as in the copy, then run them:

   ```sql
   SELECT CONCAT(
     'DROP TABLE IF EXISTS `glpi_plugin_grcmanager_', SUBSTRING(table_name, 8), '`; ',
     'CREATE TABLE `glpi_plugin_grcmanager_', SUBSTRING(table_name, 8), '` LIKE `', table_name, '`; ',
     'INSERT INTO `glpi_plugin_grcmanager_', SUBSTRING(table_name, 8), '` SELECT * FROM `', table_name, '`;'
   )
   FROM information_schema.tables
   WHERE table_schema = DATABASE()
     AND table_name LIKE 'grcbak\_%'
     AND table_name <> 'grcbak__state';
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

Large test database (see the pull request of issue #1800 for the detailed figures): the export and
the copy take from a few seconds to a few tens of seconds for hundreds of thousands of rows; the
copy runs on the database server, without going through PHP.
