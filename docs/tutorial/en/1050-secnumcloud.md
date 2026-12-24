### SecNumCloud (ANSSI): cloud provider requirements or points to check at your provider

SecNumCloud is the qualification framework of ANSSI, the French cybersecurity agency, for cloud
service providers (version 3.2 of 8 March 2022). It follows the structure of ISO 27001 Annex A and
adds its own requirements, among them the protection against non-European laws. The framework is
disabled by default and is only offered when the ISO 27001 standard is active
({{step:0870-normes-actives}}).

1. In the plugin configuration, **Frameworks** tab, open the **National guides** family, tick
   **SecNumCloud** in the ANSSI block, then click **Save**.
2. Further down the same tab, the **SecNumCloud: your role** box appears. Choose **Cloud provider**
   if you provide a cloud service and aim for the qualification (or draw on it), or **Customer of a
   cloud provider** if you host your data at a provider, then click **Save**.
3. Open the **Reference frameworks** page:
   - in the provider view, the card lists sections 5.1 to 19.6 by chapter, summarised with the
     letters of the text ("(a to e)");
   - in the customer view, it lists the points to check (qualification, service agreement, location,
     non-European laws, reversibility, end of contract...), each followed by its basis in the text
     ("Basis: 19.6 a), 19.6 b)..."; "A2" is annex 2, the ANSSI recommendations to customers).
   A red **Non-European laws** badge marks the requirements that set SecNumCloud apart from
   ISO 27001. The **Choose the view** link leads back to the setting.
4. On an Annex A control, a badge ("SecNumCloud 19.6", "SecNumCloud A2.b") shows what it covers in
   the chosen view; the state of each requirement is deduced from the linked controls, in the
   per-framework assessment and in the per-framework rate of the dashboard.

The ANSSI document is public but states no licence: the plugin only uses the section numbers and
letters, with its own summaries. Only the framework published on cyber.gouv.fr is authentic. The
mapping to Annex A is indicative: review it with your auditor.

#### Track the qualification of your cloud providers

On the customer side, record for each cloud provider whether it is qualified and until when:

1. Open the supplier, **Security** tab. The **SecNumCloud qualification** frame only appears when
   the SecNumCloud framework is enabled.
2. Tick **SecNumCloud qualified provider**, enter the **End of the qualification** and the
   **Qualified service** (offer name), then click **Save**. Check this information on the list of
   qualified providers published by ANSSI and in the service agreement.
3. A badge gives the state: **Qualification valid**, **Qualification ending soon** (less than
   90 days), **Qualification expired** or **Qualified, end date missing**.
4. The **secnumcloudexpiry** automatic action (once a day) opens a ticket in the supplier's entity
   90 days before the end date, or as soon as it has passed. The **Open the alert ticket** link of
   the frame leads to it. After the renewal, update the end date: the alert is armed again for the
   next deadline.
