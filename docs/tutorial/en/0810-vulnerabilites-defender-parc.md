### Track the Defender for Endpoint vulnerabilities in the fleet vulnerabilities (control A.8.8)

When the Microsoft Defender for Endpoint reading is ticked (see
{{step:0790-workstation-compliance-intune-defender}}), its vulnerabilities follow the same cycle as
the SentinelOne ones and the software watch. Nothing is written to Microsoft.

1. In Setup > Plugins > GRC Manager, **Connectors** tab, **Microsoft Entra ID and Microsoft Graph**
   block, the **Add the Defender vulnerabilities to the fleet vulnerability tracking** box is ticked by
   default. Untick it to keep these vulnerabilities on the Workstation compliance page only: the
   Defender source is then removed from the tracking.
2. After a Defender reading (**Read now** button of the workstation compliance, or the daily automatic
   reading), open Assets > Fleet security > **Fleet vulnerabilities**. The **Detected on the computers
   (SentinelOne, Defender for Endpoint)** card gives one line per computer and CVE, with the affected
   software and the KB fix when Defender knows it.
3. A CVE seen on the same computer by Defender and SentinelOne, or also found by the software watch,
   stays on one line: the **Sources** column shows **Defender for Endpoint** next to the others.
4. Defender gives no CVSS score: the NVD score is used when the software watch knows the CVE,
   otherwise the Defender severity (critical, high, medium, low) sets the remediation deadline. The
   KEV badge and the EPSS are shown as for the other lines.
5. With the automatic creation of fleet tickets enabled (KEV, CVSS, EPSS thresholds), the scheduled
   task creates one ticket per CVE and per entity, linking the affected computers; a computer
   affected later joins the ticket that is still open. A CVE that already has an open ticket from the
   software watch does not get a second one. The **Create a ticket** button of a line stays available.
6. When Defender no longer reports a vulnerability, it is marked as fixed at the next complete
   reading; a failed reading keeps the previous one.
