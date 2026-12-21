### Hand over a backup evidence report per group of business processes (controls A.8.13 and A.5.30)

For an audit or a customer, the backup coverage page (see step
{{step:0441-prove-important-assets-are-backed-up}}) produces a PDF report grouped by business process
category (see step {{step:0305-group-business-processes-by-category}}). You need the right of the
Asset security section, read access to computers and read access to business processes (Continuity
section). The report only holds the processes and assets of the entities you can see; it is produced
on demand and not stored; each export is recorded in the log.

1. Open Technical security > **Backup coverage**, **Backup evidence report (PDF)** box.
2. Choose a **business process category** (or all) and, if needed, one or more **business
   processes** (Ctrl + click). Leave the list empty for all the processes of the category.
3. Choose the **version**:
   - **Internal**: for the team, with the name of each asset, its last successful backup and allowed
     age (RPO), the backup job and tool, its expected profile and gaps, its last restore test, and
     the file names of the recovery test evidence;
   - **External**: for an auditor or a customer, the same figures without any technical detail.
     Left out: asset names, host names and IP addresses, backup jobs and tools, evidence file names,
     the name of the person who generates the report, and the list of assets without a process (only
     their number). Process and category names remain.
4. Click **Generate the PDF**. The report starts with summary figures (assets concerned, rate of
   recent backups, assets without a recent backup, profile compliance, restore tests, tested
   processes and attached evidence), then a table per category, then each process: RPO, RTO, assets,
   last recovery test (within the objectives or above the RTO or RPO) and whether evidence is
   attached.
5. Without a filter, a last part counts the assets to back up that no process lists: link them in
   the **Dependencies** tab of a process so that they join the right group.
