### Inform the users during an outage (service status)

During an outage, dozens of users open the same ticket. The service status ("weather of the
services") shows them what does not work and since when, directly on the home page of the
simplified interface.

1. Open **Setup > Plugins > GRC Manager**, **Risks and incidents** tab, **Service status** block.
   Tick **Show the service status** and choose the **services shown** among the business processes
   of the BIA (for example the e-mail or the intranet), then **Save**. Log in again to see the new
   tab in the menu.
2. Open **Assistance > Crisis and continuity**, **Service status** tab. Each service is
   **Operational** as long as nobody reported an issue.
3. When an outage is confirmed, click **Change the state**: choose **Outage**, **Degraded** or
   **Maintenance**, write a short message ("The e-mail is slow, our teams are working on it") and
   link the **GLPI problem** that follows the outage, and the security incident if there is a
   crisis. The users of the entities of the service see a banner on their home page at once.
4. If Uptime Kuma monitors are linked to the business process, the page **suggests** a state; click
   **Apply the suggestion** to confirm it. Nothing changes without you.
5. When the linked problem is solved, the page proposes **Set back to operational**: one click, and
   the banner disappears. The **History** button keeps each change of state, with its author and
   message, useful for the review of the incident.
6. To skip that click, tick **Set a service back to operational when its linked problem is solved**
   in the same settings block (disabled by default). As soon as the technician solves or closes the
   GLPI problem, the service turns green and its subscribers receive the usual e-mail. Linking an
   already solved problem to a service that is down does the same. The history marks this change with
   an **Automatic** badge.
7. The field **Message when a service is back to operational** contains "Service restored": change it,
   or empty it to show no message. It replaces the message of the outage when the service turns green.
8. Each change of state, made by hand or automatic, is also written in the **security audit log**
   (action **Service state changed**), with the state before and after.
