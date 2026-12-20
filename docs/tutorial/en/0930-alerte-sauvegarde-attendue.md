### Being warned when an expected backup has not arrived (control A.8.13)

A failed backup is visible; a backup that no longer runs at all often goes unnoticed. Every hour,
the alert compares the last successful backup of each asset with its backup profile (see step
{{step:0910-profils-de-sauvegarde-attendus}}) and sends a notification when it is late. You need
the right of the asset security section and read access to computers; the right to update the
section to enable the alert.

1. First define at least one backup profile (for example "Servers: a successful backup at least
   every 24 hours"). An asset without a profile is not watched.
2. Open Setup > Plugins > GRC Manager, **Assets** tab, frame **Alert when an expected backup has not
   arrived**, right below the profiles.
3. Tick **Warn when an expected backup has not arrived**, then save. The badge turns to "Alert
   enabled" and the GLPI automatic action "backupalert" is enabled (every hour).
4. Recipients are set in the GLPI notification "Expected backup missing" (link **Choose the
   recipients**): by default the CISO group of GRC Manager, and you can add profiles, groups or
   users. Each recipient must be able to read the asset security section and the computers of the
   entity of the assets listed.
5. On each run, one notification per entity lists the late assets: name, last successful backup (or
   "no successful backup known"), expected frequency and profile, with a link to the **Backup
   coverage** page.
6. No repetition: a late backup is reported only once. It is reported again only if it is resolved
   (a successful backup arrives on time, or the profile changes) and then comes back. Nothing is
   changed automatically, and no backup is started.
