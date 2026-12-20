### Write down the backup policy by type of asset and follow the gaps (control A.8.13)

A backup profile states what is expected for a type of asset: for example, critical servers backed
up every 24 hours, with a restore test every 6 months. The backup coverage page
(see step {{step:0440-prove-important-assets-are-backed-up}}) then shows the assets that do not meet
their profile. You need the right of the Asset security section and the right to read computers;
the right to change the section to save the profiles.

1. Open Setup > Plugins > GRC Manager, **Assets** tab, **Expected backup profiles by type of asset**
   frame. On the backup coverage page, the **Define the profiles** button leads there too.
2. In **Add a profile**, give a name (for example "Critical servers") and choose the **assets
   targeted**: servers, workstations, network devices or all assets concerned. You can narrow it to
   a GLPI **computer type** (for example "Hypervisor") and tick **Critical assets only**.
3. **Checked by GLPI** part: the maximum interval between two successful backups (in hours) and the
   expected frequency of restore tests (in months, 0 when no test is expected).
4. **Declared** part: retention, number of copies, offsite, offline or immutable copy, encryption.
   GLPI cannot check them: they appear as declared in the evidence.
5. Save. To change a profile, edit its fields; to remove it, tick **Delete this profile**, then save.
6. On the **Backup coverage** page, the **Expected backup profiles** frame counts the assets that
   meet their profile, that do not and that have none, then lists the assets with gaps: backups less
   frequent than the profile, no successful backup, restore never tested, too old or failed. Under
   the state of each asset, a green "Meets its profile" badge or its gaps. Each asset follows the
   most precise profile that targets it: computer type, then family, then critical assets only.
7. The gaps change neither the main state of the asset, nor the coverage rate, nor the key risk
   indicator "Critical assets without a recent backup (%)", which still depend on the RPO. On the
   form of control A.8.13, the **Expected backup profiles** frame shows the profiles and the number
   of assets with gaps.
