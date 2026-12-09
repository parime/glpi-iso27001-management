### Connect Sophos Central (read only) for alerts and fleet coverage

If your computers are protected by Sophos Central, the plugin can read, without ever changing
anything at Sophos, the protected computers and the detection alerts, like the SentinelOne connector.

1. In Sophos Central, open **Global Settings > API Credentials** and add credentials with the
   **Service Principal Read-Only** role (it sees everything and cannot change anything). Copy the
   client ID and the secret: the secret is shown only once, and credentials expire without warning.
2. In Setup > Plugins > GRC Manager, **Connectors** tab, **Sophos Central connector** card: paste
   the client ID and the secret, choose the entity of the alerts whose computer is not recognised,
   then **Save**.
3. Click **Test the connection**: the "Before you start" table shows the status of each reading
   (sign-in and data region, protected computers, alerts). A missing right or partner credentials
   are reported plainly.
4. Turn on **Fetch automatically from Sophos Central** for an hourly reading, or start a reading
   with **Fetch now** in Assistance > Security incidents > **EDR alerts import**.
5. On that page, the **Sophos Central alerts to review** card lists the detections (malware,
   unwanted application, suspicious behaviour...). Tick those that deserve an incident and click
   **Create the incidents of the selected alerts**: the incident takes the matched computer. The
   others can be set aside. Sophos computers without a GLPI computer are listed below, to match
   them in the inventory.
6. On controls A.8.7 and A.8.16 of the SoA, the **Sophos Central coverage** frame gives the share
   of computers seen by Sophos in the last 7 days, the computers in bad health and those without
   tamper protection. The **Security 360°** tab of the computer shows its protection status.
