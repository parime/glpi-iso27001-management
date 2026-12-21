### Connect ESET PROTECT (read only) for detections and fleet coverage

If your computers are protected by ESET PROTECT, the plugin can read through ESET Connect, without
ever changing anything at ESET, the managed computers and the detections, like the SentinelOne and
Sophos Central connectors.

1. In ESET PROTECT Hub (or ESET Business Account), a superuser adds a dedicated user for the API,
   turns on **Integrations** for it and gives it read-only access (**Groups & Computers: Read**
   permission in ESET PROTECT). The new user accepts the invitation and signs in to ESET PROTECT
   Hub once. The superuser account itself cannot be used.
2. In Setup > Plugins > GRC Manager, **Connectors** tab, **ESET PROTECT connector** card: choose
   the **region** of your console (Europe, Germany, United States, Canada, Japan), enter the email
   and the password of this user, choose the entity of the detections whose computer is not
   recognised, then **Save**.
3. Click **Test the connection**: the "Before you start" table shows the status of each reading
   (sign-in, managed computers, detections). A missing right is reported in plain words.
4. Turn on **Fetch automatically from ESET PROTECT** for a reading every hour, or start one with
   **Fetch now** in Assistance > Security incidents > **EDR alerts import**.
5. On that same page, the **ESET PROTECT detections to review** card lists the detections
   (malware, network attack, blocked web access...). Tick the ones that deserve an incident and
   click **Create the incidents of the selected alerts**: the incident gets the matched computer.
   The others can be set aside. ESET devices without a GLPI computer are listed below so you can
   match them in the inventory.
6. On controls A.8.7 and A.8.16 of the SoA, the **ESET PROTECT coverage** frame gives the share of
   computers enrolled and synchronized in the last 7 days, the computers flagged by ESET and the
   devices known but not managed. The **Security 360°** tab of the computer shows its status.
