### Prove that important assets are backed up (controls A.8.13 and A.5.30)

The plugin compares the machines known by your backup tools with the computers and network devices
of GLPI. It only reads: it never starts a backup or a restore and changes nothing in the tool nor in
GLPI. You need the plugin right and the native right to read computers.

1. Open Technical security > **Backup coverage**. The "What is this page for?" box recalls what is
   expected.
2. With the **Change the settings** button (Setup > Plugins > GRC Manager, **Fleet** tab), frame
   **Which assets must be backed up, and how often?**, choose the assets concerned (by default
   critical assets and servers), the default maximum age of the last successful backup (48 hours)
   and how often restores must be tested (12 months). The maximum age of an asset is the smallest
   RPO among the asset (C/I/A classification tab) and the business processes that use it; without
   any RPO, the default value applies.
3. For **Veeam Backup & Replication**, create a dedicated account with the "Veeam Backup Viewer"
   role (read only) in the Veeam console, then, with the **Set up the connection** button (**Connectors** tab of the
   configuration), enter the address of the server (for example
   `https://veeam.example.test:9419`), the account, its password and the REST API revision. The
   password is encrypted with the GLPI key and never displayed again; **Test the connection** checks the account without reading anything. On
   the backups page, **Read now from Veeam** reads,
   on your click only, the restore points of the last 31 days and the last result of each job. A
   refused or incomplete reading replaces nothing. A server with an internal address requires an
   administrator to allow internal addresses in the configuration page of the plugin, and its
   certificate must be trusted by the GLPI server.
4. For the other tools (Acronis, Commvault, Synology Active Backup, Proxmox Backup Server...), export
   as CSV the list of protected machines with the date of their last backup, then import it in
   **Backup tools**. Recognized columns: machine (`host`, `vm`, `device`, `client`, `backup-id`...),
   `ip`, job, last success (`last success`, `last backup`, `backup-time`), date of the run and
   result. A log with one line per run is accepted: the most recent run of each machine counts. A new
   import of the same tool replaces the previous one.

   To import without a click, set a **watched folder** (**Connectors** tab of the configuration,
   **Backup coverage: watched folder** frame; update right of the Asset security section and of the GLPI configuration):
   a folder under the GLPI files folder (for example `_plugins/grcmanager/backups`), the **entity** of
   the results and the **backup tool**, set here and never by the file. A scheduled export of your
   tool drops a `.csv` or `.txt` file there (same columns as the manual import); the automatic action
   `backupcoverageimport`, disabled by default, imports it every hour, then moves it into `imported`
   or `rejected`. Each file replaces the previous results of that tool in that entity. An optional
   `computers_id` column (GLPI computer ID) takes precedence over the name and the IP address; it is
   ignored when the computer does not exist, is in the trash or is outside the chosen entity. The page
   shows where the results come from (watched folder, file name, date) and the button **Import the
   folder now** runs a pass at once.

   **Offline copies** (copies to tape, disconnected media) are the copy that ransomware cannot
   encrypt, the "1" of the 3-2-1 rule. Add an optional `kind` column (or `type`, `copy`) to the
   export: the values `tape`, `bande`, `offline` or `hors ligne` mark an offline copy, any other value
   a primary backup. An offline copy is followed apart: it never changes the state or the date of the
   primary backup, the risk indicator, the alert or the run history. An import only replaces the
   lines of the kinds it contains: the tape export of a tool does not erase its primary backups, and
   the other way round. In the same settings frame as step 2, the **maximum age of an offline copy**
   is 30 days by default (`0` turns the indicator off).
5. The list **Assets that must be backed up** starts with those without any backup, then those whose
   backup is too old, then those whose last attempt failed. It gives the maximum age and where it
   comes from, and the last restore test taken from the recovery exercises: record the test on the
   process ("Recovery strategy" tab), naming the asset tested. Backed up machines that GLPI does not
   know are listed apart. As soon as an offline copy has been imported, an **Offline copy** column
   (recent, too old or none) is added, with the filter **Without a recent offline copy**.
6. Under the backup tool of an asset, the **Run history** link lists every backup run imported for
   it, most recent first: date, result (coloured badge), duration and size when the file gives them
   (columns such as `start time`, `end time`, `duration`, `size` or `transferred`), tool and job.
   Each import (file, watched folder or reading of Veeam) adds its runs and keeps the previous ones;
   importing the same file again adds nothing. The state of the asset and the risk indicator still
   come from the last known backup. The history is kept 365 days by default: change **Keep the run
   history (days)** in the same settings frame as in step 2; older runs are deleted after each import
   and by the automatic action `backupcoverageimport`. **Delete the import** removes the latest
   results of a tool, not the history. The history follows the same rights as the page.
7. On controls A.8.13 and A.5.30, the "Backup coverage" box shows the rate of recent backups, the
   critical assets without a recent backup, the failures and the critical assets without a recent
   restore test, and, as soon as an offline copy has been imported, the critical assets with a recent
   offline copy (for example "3 / 4"); the Security 360° view of an asset gives the date of its last
   offline copy. Risk indicators offer the source "Critical assets without a recent backup (%)".
