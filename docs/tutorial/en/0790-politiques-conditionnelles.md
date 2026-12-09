### Adapting a policy to the enabled frameworks and connectors

A single policy text can hold paragraphs that only apply in some cases: the NIS2 notification
deadlines when the NIS2 framework is enabled, the automatic reading of backup results when the Veeam
connector is configured, and so on.

1. Open a policy (**GRC > Policies and procedures > Security policies**), then select the paragraph concerned in the
   **Description**.
2. Below the description, in **Conditional block**, choose the framework or the connector (its
   current state is shown in brackets) and whether the block is shown when it is enabled or when it is
   not. Click **Insert a conditional block**, then save.
3. The **Preview of the conditional blocks** frame lists each block with its result (shown, hidden)
   and the reason; **Text as readers will see it** shows the rendered text, the one of the PDF
   submitted for approval and of the **My policies** tab.

Once the policy is approved, its rendered text is frozen: if a framework or a connector changes
afterwards, readers still receive the approved text and the policy shows "Rendered text changed since
approval". Then prepare a new version and have it approved. The policy templates (**GRC > Policies and procedures >
Policy templates**) list their conditional paragraphs on each card.
