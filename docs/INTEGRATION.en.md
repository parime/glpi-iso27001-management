[🇫🇷 Français](INTEGRATION.md) | [🇬🇧 English](INTEGRATION.en.md)

# Integration surface for third-party plugins (read-only)

This page lists what another GLPI plugin can read in GRC Manager without depending on its internals:
the classes, the rights to respect, the stable fields and the stable enumeration values. It answers
the request of the ERM plugin's author (issue #1634).

A contract test, `tests/Integration/IntegrationSurfaceContractTest.php`, checks in CI that every
item below still exists and is still listed on this page. It fails when one of them changes and
this page is not updated.

## Rules

1. **Go through the classes and their rights, never through the tables.** Table names and columns
   not listed here are implementation details: they may change in any version.
2. **Read-only.** No third-party plugin writes into GRC Manager's data: no `add()`, no `update()`,
   no `delete()`, no SQL query. GRC Manager offers no entry point (page, API, webhook) through which
   another plugin would write into its data.
3. **Always inside a GLPI session.** Every read is done for the logged-in user, with their rights and
   entities. GRC Manager offers no entry point without a session.
4. **Commitment.** Any change to an item of this page (class, method, right, field, value) is
   announced in `CHANGELOG.md`, under "Changed" or "Removed" of the version that contains it.

## Detecting GRC Manager

```php
$grc = Plugin::isPluginActive('grcmanager')
    && class_exists(\GlpiPlugin\Grcmanager\Risk::class);
```

When GRC Manager is missing or the user lacks the right, simply hide the matching section of your
plugin.

## Readable classes

Namespace: `GlpiPlugin\Grcmanager\`. All these classes extend `CommonDBTM`.

| Class | Content | Section right |
|---|---|---|
| `Risk` | Risk register (ISO 27001 6.1.2) | `plugin_grcmanager_risk` |
| `SupplierRisk` | Supplier risks | `plugin_grcmanager_supplier` |
| `Control` | Security controls (SoA) | `plugin_grcmanager_control` |
| `ControlTest` | Effectiveness tests of a control | `plugin_grcmanager_control` (follows the control) |
| `BusinessProcess` | Business processes, BIA, recovery objectives | `plugin_grcmanager_continuity` |
| `BusinessProcessCategory` | Business process categories (GLPI dropdown, common to all entities) | `plugin_grcmanager_continuity` |
| `ComplianceObligation` | Compliance obligations | `plugin_grcmanager_organisation` |
| `Objective` | Information security objectives (ISO 27001 6.2) | `plugin_grcmanager_improvement` |

Right names are given for information only: do not hard-code them. Ask the class.

- **Section right**: `Risk::canView()` (static method), true when the active profile may read the
  section.
- **Right on an object**: `$risk->can($id, READ)`. This check combines the section right and the
  session's entities. `canViewItem()` alone only checks the object (entities), not the section: use it
  only after `canView()`.
- **Effectiveness tests**: `$test->can($id, READ)` on a `ControlTest` requires the controls right
  and that the test's control is visible.

### Stable fields

Read from `$item->fields` after the right check on the object.

| Class | Fields |
|---|---|
| `Risk` | `id`, `entities_id`, `title`, `users_id`, `risk_level`, `residual_level` |
| `SupplierRisk` | `id`, `entities_id`, `title`, `suppliers_id`, `risk_level`, `users_id` |
| `Control` | `id`, `code` |
| `ControlTest` | `id`, `plugin_grcmanager_controls_id`, `test_date`, `result` |
| `BusinessProcess` | `id`, `entities_id`, `name`, `users_id`, `groups_id`, `businesscriticities_id`, `plugin_grcmanager_businessprocesscategories_id`, `mtpd_hours`, `rto_hours`, `rpo_hours` |
| `BusinessProcessCategory` | `id`, `name`, `comment` |
| `ComplianceObligation` | `id`, `entities_id`, `title` |
| `Objective` | `id`, `entities_id`, `title` |

### Read methods

| Method | Returns | Check before calling |
|---|---|---|
| `Control::getLinkedRisks(int $controlId)` | `[risk id => title]`, limited to the session's entities | `(new Control())->can($controlId, READ)` and `Risk::canView()` |
| `ControlTest::getForControl(int $controlId)` | test rows, most recent first | `(new Control())->can($controlId, READ)` |
| `BackupCoverage::assetBackupStatus(CommonDBTM $item)` | backup coverage status of the asset, or `null` | none: the method applies the rights itself |
| `BackupCoverage::assetBackupRuns(CommonDBTM $item, int $limit = 200)` | backup runs of the asset, most recent first, or `null` | none: the method applies the rights itself |

## Stable enumeration values

Only the keys are stable. Labels are translated and may change: never compare them.

- **Risk levels** (`risk_level`, `residual_level` of `Risk` and `risk_level` of `SupplierRisk`):
  `low`, `medium`, `high`, `critical`. Source: `Services\Risk\RiskScale::LEVELS` and the keys of
  `Risk::getRiskLevels()`. `residual_level` is empty until the residual risk is assessed.
- **Test results** (`result` of `ControlTest`): `effective`, `partial`, `ineffective`.
  Source: `Services\Control\ControlTestRules::RESULTS` and the keys of `ControlTest::getResults()`.

## Business continuity: RTO, RPO and MTPD of a process

After `$process->can($id, READ)` on a `BusinessProcess`:

- `mtpd_hours`: maximum tolerable period of disruption (MTPD);
- `rto_hours`: recovery time objective (RTO);
- `rpo_hours`: recovery point objective (RPO).

All three are integers in **hours**. `0` means "not set".

**Process category** (since issue #1644): `plugin_grcmanager_businessprocesscategories_id` is the identifier of the
process's `BusinessProcessCategory`, `0` when the process has no category. Read the category name
with `BusinessProcessCategory::canView()` then `$category->getFromDB($id)`; the categories are
common to all entities. Processes can also be grouped by `businesscriticities_id` (business
criticality, GLPI's native `BusinessCriticity` dropdown) and `groups_id` (responsible department,
GLPI `Group`).

## Backup coverage of an asset

`BackupCoverage::assetBackupStatus(CommonDBTM $item): ?array` returns the status computed by the
"Backup coverage" page, for the logged-in user. It returns `null` when:

- the session lacks the read right on the asset section (`plugin_grcmanager_asset`) or cannot see
  computers;
- the user cannot see this asset (right on its type and session entities);
- no backup tool has been imported yet, or the asset is outside the configured scope.

Otherwise the array always has these keys:

| Key | Type | Values |
|---|---|---|
| `status` | string | `none` (no known backup), `too_old` (last success older than the allowed age), `failed` (last attempt failed, previous success still within the allowed age), `ok` |
| `rpo_met` | boolean | true when the last successful backup is within the allowed age (`ok` or `failed`) |
| `last_success` | string or `null` | date and time of the last successful backup (`Y-m-d H:i:s`) |
| `last_attempt` | string or `null` | date and time of the last attempt |
| `last_result` | string | `success`, `warning`, `failed`, `unknown` |
| `allowed_hours` | integer | allowed age, in hours |
| `limit_origin` | string | where the allowed age comes from: `asset` (asset RPO), `process` (RPO of a business process), `default` (default setting) |
| `restore` | string | last restore test: `recent`, `old`, `failed`, `never` |
| `restore_date` | string or `null` | date of the last restore test (`Y-m-d`) |

This method only gives the latest known snapshot. The history of the runs is read with
`BackupCoverage::assetBackupRuns()` (below); it never changes this status.

## Backup run history of an asset

`BackupCoverage::assetBackupRuns(CommonDBTM $item, int $limit = 200): ?array` returns the backup
runs known for the asset (computer or network device), most recent first, at most `$limit`
(between 1 and 200), within the session's entities. Each import (CSV file, watched folder, reading
of Veeam) adds its runs; importing the same export again adds nothing. Runs older than the retention
set in the plugin configuration (Fleet tab, 365 days by default) are deleted.

It returns `null` when the session cannot see the backup coverage (same rights as
`assetBackupStatus()`), when the user cannot see this asset, or for another type of object; an empty
list when no run is known. Each run always has these keys:

| Key | Type | Values |
|---|---|---|
| `date` | string | date and time of the run (end, or the only known date), `Y-m-d H:i:s` |
| `started_at` | string or `null` | start of the run when the tool gives it |
| `duration_seconds` | integer or `null` | duration, in seconds (given by the tool, or end minus start) |
| `result` | string | `success`, `warning`, `failed`, `unknown` |
| `size_bytes` | integer or `null` | size of the backup or of the data transferred, in bytes, when the tool gives it |
| `source` | string | backup tool: `veeam`, `acronis`, `commvault`, `synology`, `proxmox`, `other` |
| `origin` | string | how the run was read: `csv` (manual import), `folder` (watched folder), `api` (Veeam connector) |
| `job` | string | backup job, empty when unknown |

A Veeam run comes from a restore point: its result is `success`, without duration or size.

## What stays internal

Everything not on this page, in particular:

- table names and link tables (for example control-risk links: use `Control::getLinkedRisks()`);
- the other columns and the other enumerations (statuses, treatments, risk categories);
- the rows of `BackupCoverage::assetRow()`, `BackupCoverage::pageData()` and
  `BusinessProcessRecovery::forItem()`, built for display (translated labels, keys that follow the
  screen);
- right names, given for information only.

Need another item? Open an issue: if it can be read safely while respecting rights, it will be added
here and to the contract test.
