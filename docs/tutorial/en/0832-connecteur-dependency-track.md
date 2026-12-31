### Connect OWASP Dependency-Track (read only) for the analysis of application components

Dependency-Track, free software from OWASP, continuously analyses the software bills of materials
(SBOM) of your applications and finds their vulnerable components. The plugin reads its results,
without ever changing anything there, to show them next to your applications.

1. In Dependency-Track, **Administration > Access Management > Teams**: create a team for GLPI and
   give it only the **VIEW_PORTFOLIO**, **VIEW_VULNERABILITY** and **VIEW_POLICY_VIOLATION**
   permissions. Generate an API key for this team and copy it at once.
2. In Setup > Plugins > GRC Manager, **Connectors** tab, **OWASP Dependency-Track connector**
   card: enter the address of the API server (HTTPS), paste the key, then **Save**. A server on an
   internal address requires allowing internal addresses (**Outgoing connections** card).
3. Click **Test the connection**: the server version, the team of the key and the status of each
   permission are shown. A key that could also change Dependency-Track is reported.
4. Turn on **Read Dependency-Track automatically** for one reading a day, or open an application
   (Assets > Appliances), **SBOM and VEX** tab, and click **Read now**.
5. In the same tab, choose the Dependency-Track project of the application (the one with the same
   name is proposed) and click **Link**. The tab then shows the vulnerabilities by severity, the
   findings with their analysis state (not analysed, in triage, exploitable, false positive, not
   affected, resolved) and the broken policies. **Create a ticket** opens a ticket linked to the
   application for one finding.
6. The **Fleet vulnerabilities** page lists the open findings of all linked applications, with the
   KEV and EPSS signals. On controls A.8.28 and A.8.30 of the SoA, the **Software composition
   analysis (Dependency-Track)** frame sums up the applications analysed, the open critical or high
   findings, those not analysed yet and the blocking policy violations.
7. To follow this number over time, create a risk indicator (KRI) with the source **Open critical or
   high findings of the applications (Dependency-Track)**, or add the card of the same name to a
   dashboard. Only the applications linked to a project already read are counted.
