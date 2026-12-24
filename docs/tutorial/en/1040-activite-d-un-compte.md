### Trace the activity of an account (investigation, logging audit)

During an investigation (security incident, compromised account, contentious departure) or a
logging audit (ISO/IEC 27001, controls A.8.15 and A.5.28), **Assistance > Security incidents**,
**Account activity** tab, shows what an account did in GLPI over a period. The view needs the right
on the sensitive registers; each consultation is written to the security audit log.

1. Choose the **account** and the **period** (30 days by default, 366 days at most), then, if
   needed, an **item type** or an **action** (creation, modification, deletion, logins,
   impersonations, document downloads).
2. Read the three parts: **Actions on items** (GLPI native history), **Logins and
   impersonations** (GLPI event log), **Document downloads**. Only the lines you are allowed to
   read are detailed: an item of another entity, or a history without the GLPI **Historical**
   right (or **System logs** for logins), is counted without being named.
3. To keep evidence, choose the security incident and click **Attach to the incident**: the
   extract is frozen as CSV and PDF (with the SHA-256 fingerprint of the CSV), attached to the
   incident and sealed in its **Integrity and evidence** tab, readable only by the readers of the
   incident.

GLPI does not record who opens a document. For investigations, you can tick **Record the download
of every document** in **Setup > Plugins > GRC Manager**, **General** tab, **Account activity:
document downloads** block (off by default). Set the retention period (365 days by default, 0 for
no limit) and list the technical accounts not to record (inventory agent, log collector). These are
personal data: write this processing in your record of processing activities and inform employees.
