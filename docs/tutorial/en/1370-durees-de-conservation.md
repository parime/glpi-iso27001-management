### Set the retention periods and follow the data past them (GDPR)

The GDPR requires personal data to be kept no longer than necessary. The retention schedule says, for each
category of data, how long, from when and why.

1. Open **Setup > Plugins > GRC Manager**, **People** tab, **GDPR: retention schedule** frame. Click **Load
   the starter set**: it adds lines to your active entity and leaves the existing ones unchanged.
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
   approval, an incident or a data breach, account still in the directory.
5. Check the list, tick the confirmation and confirm within the hour. Only this list is handled; an item
   changed in the meantime is left out. The report stays in the page, without any name.

The documents go to the trash of GLPI, where they can be restored until you empty it. The anonymization of an
account is permanent; its tickets and their statistics are kept. The tickets themselves are only listed.

The list itself changes nothing. It only shows the items you can read in your entities; the
tickets need the right to see all tickets. GLPI does not keep the date an account was disabled: the period
runs from its last change. An exception in progress on an account also blocks its anonymization from an
erasure request.
