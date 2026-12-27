### See the activity of an account

**GRC & Compliance > Access and accounts > Accounts > Account activity** shows what an account did in GLPI over
a period, from the traces GLPI already keeps: items created, modified, moved to the trash or linked
(history of each item), successful, failed or denied logins and impersonations (event log),
downloaded documents. Useful for a security incident, a compromised account, a contentious
departure, or to show that the logging works (controls A.8.15 and A.5.28).

1. Choose the account and the period (the last 30 days by default), if needed a type of item or a
   type of action, then click **Show the activity**.
2. Only the items you can read are detailed; the others are counted without being named. An action
   done under a taken identity is flagged by a badge.
3. **Export (CSV)** or **Export (PDF)**; or choose an open incident and click **Attach to the
   incident**: the CSV and the PDF (which carries the fingerprint of the CSV) are sealed in the
   "Integrity and evidence" tab of the incident.

The screen requires the right on sensitive registers with the right to read users; logins also
require the right to read the GLPI logs. Each consultation and each export is recorded in the
security audit log.

GLPI does not record the opening of a document. To record it, enable **Log the downloads of all
documents** in the plugin configuration (**People and policies** tab): retention period (180 days
by default, 3 years at most) and technical accounts excluded (inventory agent, collector). These
are personal data: write this processing in your record of processing activities and inform the
users. The downloads of the restricted documents of the plugin are always recorded.
