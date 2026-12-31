### Let an approver without rights answer and entrust records to the DPO group

**Continuity plans** (**Assistance > Crisis and continuity > Continuity and recovery plans**)

1. Link the covered processes to the plan first. In the **Dependencies** tab, GLPI proposes the items they depend on,
   read from the information system map. Tick those to restore, then **Add the ticked items**. Then give the recovery
   order: 1 comes first, the same number means two items are restored in parallel.
2. The approver needs no right on continuity. They find the plan in **My GRC space**, read the frozen version in PDF and
   answer. If they are absent, the substitute declared in their GLPI preferences answers for them, provided you ticked
   **Continuity plan approval** among the delegable decisions (**Setup**, **People** tab).

**Privacy** (**GRC > Privacy (GDPR)**)

1. Choose the DPO group in **Setup**, **People** tab, **ISMS roles** block.
2. A new data subject request or a new breach proposes this group as the **group in charge**. As long as nobody is
   named, the record appears in **My GRC space** for every member of the group who can read it.
3. In the **DPIA** tab of a processing activity, a member of the DPO group clicks **Sign the opinion** once the opinion
   is recorded. If the assessment changes afterwards, the signature is removed.

**Emails**: in **Setup > Notifications**, enable the ones you want. They are shipped disabled: approval requested,
decision, plan to review, new request or breach, deadline close or passed. An email only goes to a person who can read
the item. Privacy emails never name anyone. If an older notification lacks the DPO group, the **ISMS roles** block
offers to add it.
