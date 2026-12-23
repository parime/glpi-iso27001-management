### Track the SentinelOne vulnerabilities in the fleet vulnerabilities (control A.8.8)

When the SentinelOne connector is configured (Setup > Plugins > GRC Manager, **Connectors** tab),
its application vulnerabilities follow the same cycle as those of the software watch. Without the
connector, nothing below appears.

1. In the connector card, set if needed the **minimum severity of the imported vulnerabilities**
   and the **request timeout** (20 seconds by default, up to 300 for a console that answers
   slowly).
2. After each SentinelOne reading (automatic action or reading on demand), open Assets > Fleet
   security > **Fleet vulnerabilities**. The **Detected on the computers (SentinelOne, Defender for Endpoint)** card gives
   one line per computer and CVE, with the affected applications, the CVSS score, the EPSS, the KEV
   badge and the first detection date.
3. The same CVE seen on the same computer by SentinelOne and by Wazuh, or also found by the software
   watch, stays on one line: the **Sources** column lists them all.
4. With the remediation deadline policy turned on, each line shows its deadline (on time, due soon,
   overdue). The **Priority** and **Overdue** filters of the page also apply to this card.
5. If the fix cannot be made in time, **Request a waiver** opens a waiver prefilled with the CVE;
   once approved, the deadline becomes its end date.
6. **Create a ticket** opens a remediation ticket linked to the computer, with the CVE, the
   applications, the sources and the deadline. One ticket per vulnerability: the button then
   becomes **Open the ticket**.
7. When SentinelOne no longer reports the vulnerability, the line is marked as fixed and leaves the
   list; the summary counts the fixes of the last 90 days. If it comes back, the line is reopened
   with its original first detection date.
8. **Several sites** (issue #1797): if each site has its own SentinelOne API key, click **Add a
   SentinelOne connection** in the connector card, once per site: site name, console address, API
   key, GLPI entity of the alerts whose computer is not found, then **Test the connection**. Each
   connection shows the date and status of its last reading; a failing connection does not stop the
   others. From two connections on, the card above offers a **SentinelOne site** filter.
