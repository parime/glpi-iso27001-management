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

This page never deletes or anonymizes anything. It only shows the items you can read in your entities; the
tickets need the right to see all tickets. GLPI does not keep the date an account was disabled: the period
runs from its last change. An exception in progress on an account also blocks its anonymization from an
erasure request.
