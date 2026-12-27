### Carry out an access or erasure request (GDPR) in GLPI

A data subject request follows its deadline in the register; the **Execution in GLPI** tab of the
request helps to handle it.

1. Open the request, **Execution in GLPI** tab. Check the identity of the person, then choose their
   **GLPI account** and save. If they have no account, there is nothing to do in GLPI.
2. The **Where the person appears** frame counts their data by category, in the entities of your
   session: account, tickets, followups, documents, assigned equipment, reservations, history, and
   the records of the plugin (policy acknowledgements, training...). Each link opens the details.
3. **Right of access**: **Attach the report (PDF)** adds to the request, Documents tab, a readable
   report of their data; **Download the data (JSON)** gives the same content for a machine. These
   files contain personal data: send them only to the person, by a secure channel.
4. **Right to erasure** (request of type "Erasure"): **Prepare the anonymization (preview)** shows
   what will be changed and what will be kept, with the reason. Nothing is done at this step. If the
   account comes from a directory (LDAP), remove the person from the directory first.
5. Tick the confirmation box, and if needed **Also set the request to "Answered"**, then
   **Anonymize the account**. The tickets and the equipment keep their links; the account is
   disabled and renamed according to the model set in **Setup > Plugins > GRC Manager**, **People**
   tab. A report is attached to the request and the action is recorded in the audit log.

You need the right to update the request; the anonymization also needs the right to permanently
delete in the GDPR register and the right to update the account.
