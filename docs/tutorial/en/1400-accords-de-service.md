### Follow the service agreements with your customers

Do you provide services to several customers, internal or external? This section keeps what you promised to
each of them, prepares the report to hand over and keeps the minutes of the meetings. It appears under
**Assistance > Service agreements** when the **ISO/IEC 20000-1** framework is enabled
({{step:1005-iso20000-services-it}}). You need the plugin right on regulations.

1. Click **Add**, name the agreement and choose the customer. Take its **GLPI entity** if it has one: it
   separates its tickets from those of the others and makes the figures possible. The customer cannot be
   changed afterwards. Give the start date, the owner and how often you report and meet, then set the status
   to **In force**.
2. In the **Services and service levels** tab, add the appliances covered and the SLAs promised, with the
   share of tickets to handle in time (for example 95%).
3. In the **Service reports** tab, click **Prepare a report**: the period suggested follows the last report.
   Read the figures, write your analysis, then click **Save and issue the report** once the period is over.
   Download the PDF and hand it to the customer yourself: nothing is sent automatically.
4. In the **Service reviews** tab, plan the meeting with the customer. After the meeting, fill in the
   participants, the findings and the decisions. In the **Actions decided** tab, create one nonconformity
   for each action to follow. Finish with **Save and close the review**.

An issued report and a closed review can no longer be changed or deleted; attach the signed minutes in the
**Documents** tab.

**Why is a figure "unknown"?** Because the customer is not a GLPI entity, because you cannot see all its
entities, or because you are not allowed to read these items. The reason is written next to it. A ticket
without a deadline also counts as unknown, and the result of an SLA is only given when these tickets cannot
change it. The availability of the services is shown as "not tracked".

The child entities of a customer are counted if you ask for it, except those that have their own agreement.
The due dates appear in **My GRC space** for the owner of the agreement. The values suggested for a new
agreement are set in **Setup > Plugins > GRC Manager**, **Frameworks** tab, **Service agreements: suggested
values** block.
