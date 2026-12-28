### Set the retention periods and follow the data past them (GDPR)

The GDPR requires personal data to be kept no longer than necessary. The retention schedule says, for each
category of data, how long, from when and why.

1. Open **Setup > Plugins > GRC Manager**, **People** tab, frame
   **GDPR: how long to keep each category of personal data**. Click **Load the starter set**: it adds lines
   to your active entity and leaves the existing ones unchanged.
2. Open each line with **Edit**. Check the period, the starting point and the reference text, adapt them,
   then fill in **Validated by your organisation on**. The starter set is a starting point to validate,
   not legal advice. A line marked **Period to be set** has no verified official period: your
   organisation decides it.
3. To follow GLPI data, choose **GLPI data listed**: closed tickets, disabled accounts or documents of a
   heading.
4. On a processing activity of the register, choose the lines that apply in **Retention schedule**. The
   free text stays as a comment.
5. In the **Privacy (GDPR)** section, **Data retention periods** page, click **See the due data**. The
   oldest items come first.
6. An item must be kept longer (litigation, legal hold)? Click **Record an exception**, give the
   justification and, if you know it, the end date. The item leaves the list until that date; the
   **Exceptions** tab shows them all.

Disposing of due data is optional and disabled by default. A person launches each operation; nothing is ever
automatic.

1. In the same frame of the configuration, tick **Allow the disposal of due data**.
2. In **Administration > Profiles**, tab of the plugin, give the right **Dispose of data past their retention
   period (GDPR)** only to the people in charge: nobody has it at first, not even the Super-Admin.
3. The line must be validated by your organisation and its final action must be **Deletion** for documents,
   or **Anonymization** for disabled accounts.
4. In the list of due data, click **Prepare the disposal of this page (preview)**. The preview shows what
   will be handled and what is kept, with the reason: exception in progress, item cited by a register, an
   approval, an incident or a data breach, document used by another plugin or attached to a ticket, a problem
   or a change that is not closed, account still in the directory. Under each document, the preview says what
   it is still attached to (type and number): contract, equipment, knowledge base.
5. Check the list, tick the confirmation and confirm within the hour. Only this list is handled; an item
   changed in the meantime is left out. The report stays in the page, without any name.

An account cited by a decision (approval, risk acceptance, review, incident) is kept. An account that only
appears in acknowledgements, trainings or meetings is not: the preview gives their number; after the
anonymization, these lines stay but the name disappears. If you must prove who followed a training, export these
lines before confirming.

With GLPI 12, GLPI asks for your password again before opening the list of accounts, then every 15 minutes. The
operation then goes on; a preview already prepared is not lost.

For an account, the preview names the other plugins that mention it, but GRC Manager cannot tell whether they
use it as proof, for example the signature of a handover form. Check these accounts and export the signed
documents before confirming: the name of the person will be lost there too.

If GRC Manager cannot read everything that uses an item, nothing is erased and a message says so. An operation
that was interrupted (failure, time limit) is marked **Interrupted**: its report shows the items not handled. It
never resumes; prepare a new preview.

The documents go to the trash of GLPI, where they can be restored until you empty it. The anonymization of an
account is permanent; its tickets and their statistics are kept. The tickets themselves are only listed.

Control A.5.34 shows the share of due data handled within 90 days. This delay is a choice of GRC Manager, not a
rule of the GDPR, which only asks not to keep data longer than necessary.

Uninstalling the plugin also deletes the reports. Before uninstalling, open each one in the **Disposal reports**
frame and print it, or save it as PDF, with your browser.

The list itself changes nothing. It only shows the items you can read in your entities; the
tickets need the right to see all tickets. GLPI does not keep the date an account was disabled: the period
runs from its last change. An exception in progress on an account also blocks its anonymization from an
erasure request.
