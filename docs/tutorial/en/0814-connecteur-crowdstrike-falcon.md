### Connect CrowdStrike Falcon (read only) for alerts and fleet coverage

If your computers are protected by CrowdStrike Falcon, the plugin can read the hosts (with the
version of their sensor) and the alerts, without ever changing anything in CrowdStrike, like the
SentinelOne, Sophos Central and ESET PROTECT connectors.

1. In the Falcon console, open **Support and resources > API clients and keys** and add an API
   client for GLPI. Tick only the **Read** scope of **Hosts** and **Alerts**. Copy the client ID
   and the secret: the secret is shown only once.
2. In Setup > Plugins > GRC Manager, **Connectors** tab, **CrowdStrike Falcon connector** card:
   choose the **cloud** of your console (US-1, US-2, EU-1, US-GOV-1), enter the client ID and the
   secret, choose the entity of the alerts whose computer is not found, then **Save**. The secret
   is encrypted with the GLPI key and never displayed again.
3. Click **Test the connection**: the "Before you start" table shows the status of each reading
   (token, hosts, alerts). A missing scope is reported in plain words.
4. Turn on **Fetch automatically from CrowdStrike Falcon** for a reading every hour, or start a
   reading with **Fetch now** in Assistance > Security incidents > **EDR alerts import**.
5. On that same page, the **CrowdStrike Falcon alerts to review** card lists the alerts, with the
   MITRE ATT&CK tactic and technique when CrowdStrike gives them. Tick those that deserve an
   incident and click **Create the incidents of the selected alerts**: the incident gets the
   matched computer. The others can be set aside. The CrowdStrike hosts without a GLPI computer are
   listed below, to match them in the inventory.
6. On controls A.8.7 and A.8.16 of the SoA, the **CrowdStrike Falcon coverage** frame gives the
   share of computers seen by the console in the last 7 days and the hosts it no longer sees. The
   **Security 360°** tab of the computer shows its status.

No action is ever sent to the computers: no containment, no alert status changed.
