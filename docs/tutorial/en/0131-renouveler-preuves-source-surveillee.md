### Renew evidence from a folder or SharePoint

Evidence produced on a regular basis (backup report, log review, renewed certificate) can follow the
place where it is dropped. An administrator first sets, in **Configuration > Plugins > GRC Manager**,
**Connectors** tab, the **Evidence: watched sources** block: the evidence folder (under the GLPI files
folder) and, if wanted, the allowed SharePoint libraries, one per line
(`https://example.sharepoint.com/sites/Quality | Documents`), read with the Microsoft Entra ID
connection already configured.

In the **Evidence validities** tab of the item, first save a validity, then, under **Renewal from a
watched source**, choose the source (server sub-folder or SharePoint library) and the validity
duration, and save. **Check now** looks for a newer file; when there is one, GRC proposes a new date
(file date + duration). **Import the file and renew** copies the file into the GLPI documents, attaches
it to the item, then applies the date; the previous document stays in place. **Renew the validity**
applies the date without copying the file, **Ignore this file** sets it aside: everything is recorded in
the audit log. Nothing changes without that click, and nothing is written in the
folder or in SharePoint. The daily automatic action `evidencesourcewatch`, disabled by default, runs
the same check every day.

To warn the renewal owner by email, enable the "Evidence renewal proposed" notification in
**Setup > Notifications** (disabled at first).
