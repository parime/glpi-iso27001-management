### Find security incidents and crisis management in Assistance

Everything used to handle an incident or a crisis is in the **Assistance** menu, next to tickets,
problems and changes:

1. **Assistance > Security incidents**, right after **Changes**. The tabs at the top of the list
   open the incident tools: **Remediation playbooks**, **EDR alerts import** (CSV file from an EDR
   or XDR console, and review of the SentinelOne alerts) and **Security audit log**. Notifications
   to the authorities are made from the incident form.
   The audit log shows the entries of the entities selected in the session. Entries without a known
   entity (general settings, entries written before the version that records the entity) require a
   profile on the root entity with its sub-entities. **Check integrity** always covers the whole log;
   without access to the whole log, only the result is shown and the CSV export has no fingerprints.
2. **Assistance > Crisis and continuity** opens on an overview page with grouped cards:
   **Prepare** (business processes and BIA, crisis scenarios), **Train** (crisis exercises, recovery
   test programme, with the tests overdue or failed) and **Communicate** (crisis message
   templates). Each card only appears with the right of its screen.
3. SentinelOne connector: the console address, the token and **Test the connection** stay in
   **Setup > Plugins > GRC Manager**, **Connectors** tab. The **Fetch now** button, the result of
   the last read and the agents without a GLPI computer are on the **EDR alerts import** page,
   above the alerts to review.

The menu is kept in the session: the new organization appears at the next login.

**Webhook error message on a followup or a solution.** If a GLPI webhook is active on followups or
solutions, GLPI shows "An error occurred raising ... webhook..." in red when a followup or a solution is
added, updated or deleted on a security incident, by hand or by GRC Manager. **The followup or solution is
saved**: only the webhook is not sent.

- **Why**: for a followup or a solution, GLPI webhooks only know tickets, changes and problems. GRC Manager cannot add its incidents to
  them, nor remove this message without the risk of hiding another one.
- **How to avoid it**: a webhook only follows the items of its entity, and of its sub-entities if the option
  is ticked. Put the security incidents in an entity that the webhook does not cover, or disable the webhooks
  on followups and solutions if nobody uses them. A filter on the webhook is not enough: GLPI applies it after
  the error.
