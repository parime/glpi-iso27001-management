### Export the blocked controls and be warned about competences and licenses

**Filter and export the blocked controls.**

1. Open **Blocked controls** in the tab bar of the Compliance section.
2. In the list of categories, choose for example **Policy**, then **Filter**: the page shows and counts only the
   blockers of this category. **Remove the filter** goes back to all categories.
3. Click **Export (CSV)**: the file contains the blockers shown, with the same filter and the same
   sort order. It opens in a spreadsheet.

The page also reports:

- a policy **awaiting approval** or **rejected** (A.5.1);
- the **Statement of Applicability not approved**, shown only once at the top of the page;
- with the Docker Inventory plugin: an outdated import (A.5.9), vulnerable images (A.8.8), a risky
  configuration or an expired exception (A.8.9);
- with the AssetSign plugin: handover or return forms expired without signature (A.5.9, A.5.10,
  A.5.11) and the IT charter not signed by everyone (A.5.10, A.6.3).

You only see and export what your GLPI rights and your entities allow you to read.

**Warn the line manager about a competence gap.** The line manager is the one set on the user form
in GLPI.

1. Open **Setup > Notifications > Notifications**, then "GRC Manager - Competence gaps without
   planned training".
2. In the **Recipients** tab, add **Line manager of the person**. The manager receives the gaps of
   their own team, provided they have the right to read the competences.

Each recipient receives the gaps of the entities they can read. A gap that was filled and comes back,
for example after a training expires, is reported again.

**Be warned before a software license expires.**

1. In the plugin configuration, **Fleet** tab, find **Alert before a software license expires**
   (disabled by default).
2. Turn on **Warn before a license in use expires**, then click **Save**. The number of days is set
   in the block of the monitored licenses, just above.
3. Once a day, GLPI sends one notification per entity, to the CISO group by default. A license is
   reported once per expiration date.

GLPI also has its own license alert, in the notifications of the entity: enable only one of the two
to avoid duplicate emails.
