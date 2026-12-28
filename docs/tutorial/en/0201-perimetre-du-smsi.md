### Write and have the ISMS scope approved (clause 4.3)

The ISMS scope says what the management system covers, what it leaves out and why, and how it
connects to what stays outside. It is a mandatory ISMS document: management approves it and it is
reviewed at least once a year.

1. Choose the entity at the top of GLPI, then open **GRC & Compliance > ISMS organisation >
   Requirements and scope > ISMS scope**. The banner shows whether the scope is **approved**,
   **changed** since the approved version or **never approved**, and what is still missing.
2. In **Scope statement**, write a short summary of the scope, then its organisational, physical
   (sites) and technical boundaries. The grey examples in the fields show what is expected. Click
   **Save**.
3. In **Included in the scope**, add what the ISMS covers: pick a GLPI object (entity, location,
   business process, appliance, group, supplier) or describe the element in the text field.
4. In **Excluded from the scope**, add what is deliberately left out, each time with its
   **justification**. In **Interface or dependency**, add the suppliers, parent company or external
   services the ISMS exchanges with, and the **nature of the exchange**.
5. **Consistency checks** lists the suppliers with a high or critical risk that are missing from
   the interfaces, and the excluded business processes that still carry risks of the register.
6. Click **Draft (PDF)** to read the document, then, in **Have the scope approved by management**,
   enter the reason (for example "First version"), choose the approvers and click **Freeze and send
   for approval**. You cannot approve your own request.
7. Each approver sees **ISMS scope to approve** in **My GRC space**, even without any right on the
   plugin, reads the frozen PDF and approves or rejects it. The **revision history** keeps every
   version with its SHA-256 fingerprint; the approved PDF is the document to show.
8. The requirement **4.3** of the ISMS requirements links to this page and shows the state of the
   scope. The review frequency and the approvers proposed by default are set in **Setup > Plugins >
   GRC Manager > People and policies**.
