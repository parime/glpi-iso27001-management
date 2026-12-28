### Connect Trend Vision One (read only) for alerts and fleet coverage

If your computers are protected by Trend Vision One, the plugin can read the Workbench alerts and the
endpoint inventory, without ever changing anything at Trend, like the SentinelOne and CrowdStrike
Falcon connectors.

1. In the Trend Vision One console, create a role for GLPI with only these read permissions:
   **Workbench: View, filter, and search** and, if you want the fleet coverage, **Endpoint Inventory:
   View**.
2. Open **Administration > API Keys**, add a key with this role and copy it: it is shown only once.
   Note its expiry date (one year by default): the reading stops when the key expires.
3. In Setup > Plugins > GRC Manager, **Connectors** tab, **Trend Vision One connector** card: choose
   your **region**, paste the **API key**, choose the entity of the alerts whose computer is not
   recognised, then **Save**. The key is encrypted with the GLPI key and never displayed again.
4. Click **Test the connection**: the "Before you start" table shows the state of each reading. A
   missing permission is clearly reported.
5. Turn on **Fetch automatically from Trend Vision One** to read every hour, or start a reading with
   **Fetch now** in Assistance > Security incidents > **EDR alerts import**. The first reading goes
   back 30 days.
6. On the same page, the **Trend Vision One alerts to review** card lists the alerts. Tick those that
   deserve an incident and click **Create the incidents of the selected alerts**: the incident takes
   the computer and the MITRE ATT&CK techniques. The others can be set aside. If an alert affects
   several computers, only the first one is taken: open the console to see the others.
7. On controls A.8.7 and A.8.16 of the SoA, the **Trend Vision One coverage** frame gives the share of
   computers whose protection was seen in the last 7 days and the endpoints whose detection and
   response is turned off. The **Security 360°** tab of the computer shows its state.

No action is sent to Trend: no isolation, no change of alert status.
