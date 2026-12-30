### Read the NMS monitoring (controls A.8.16, A.8.6 and A.5.30)

The auditor asks how servers and services are monitored, whether they are as available as planned
and whether their capacity is followed up. The **Monitoring (NMS)** module reads your network
monitoring system **in read only** (Zabbix, ManageEngine OpManager, LibreNMS, Paessler PRTG or
Centreon) and matches its hosts with the computers and network devices of GLPI; it never changes anything in the
tool. It needs the plugin right and the native read right on computers.

1. Prepare a read account in your tool:
   - **Zabbix**: Users > User roles, a role of type User whose API is limited to host.get,
     problem.get, event.get, service.get, sla.get, sla.getsli, item.get, trend.get and history.get
     (the last three for the measured availability of the hosts); Users > Users, a user with this
     role in a group that can read the host groups to monitor; Users > API tokens, a token for it.
   - **OpManager**: Settings > User Management, a read-only user on the devices to monitor, with
     REST API access enabled (disabled by default); logged in as this user, gear icon > Quick
     Links > REST API Key to copy its key.
   - **LibreNMS**: gear menu > Manage Users, a user with the **Global Read** level, which can read
     everything and change nothing; gear menu > API > API Tokens, a token for it.
   - **PRTG**: Setup > System Administration > User Accounts, a read-only user, in a user group
     with read access to the groups to monitor; logged in as this user, Setup > Account Settings >
     API Keys, a key with read access.
   - **Centreon** (documentation checked from version 24.10): Configuration > Users > Contacts/Users,
     a dedicated user, not an administrator, with only the **Realtime API** field checked;
     Administration > ACL, an access group limited to the hosts and services to monitor, with no
     action allowed (a user without an access group reads nothing); Administration > Authentication
     Tokens, a token of type **API** for this user. This token is valid for a limited time: note its
     expiry date to replace it in time. If you give no path after the server name, `/centreon` is
     added.
2. Open Setup > Plugins > GRC Manager, **Connectors** tab (or the **Set up the connection** button
   of Technical security > **Monitoring (NMS)**). Choose the **NMS type** (Zabbix by default): only
   the fields of this type are shown, those of the other types are kept. Enter the name or IP
   address of the server, with a path if needed (for example `zabbix.example.test/zabbix`), and its
   port in the next field: the plugin adds the protocol itself. The **Use HTTP (not encrypted)** box
   only appears when internal addresses are allowed (plugin configuration > Outgoing connections).
   Enter the token or key, choose the entity of the readings, then save; **Test the connection**
   checks the address and the secret without saving anything. The token or key is encrypted by
   GLPI and never displayed again.
3. On the **Monitoring (NMS)** page, click **Read now**. A failed reading does not replace the
   previous one; the "Read automatically every day" box enables the "zabbix" automatic action (name
   kept for all tools), disabled by default.
4. In **Which assets must be monitored?**, choose the assets concerned (critical assets, servers and
   network devices, by default) and the period of the problems.
5. The counters give the rate of monitored assets, the **critical assets not monitored**, the open
   high-severity problems and the saturated assets (disk, memory, processor); with Zabbix, also the
   lowest service availability. The list of assets shows for each its monitoring, its measured
   availability, its open problems and its longest outage compared with the RTO of the business
   processes that depend on it.
6. In **Problems of the last N days**, a high-severity problem can be **proposed as a security
   incident** or turned into a **ticket**: it is only created on your click. A problem acknowledged
   in the tool has the badge "Acknowledged in" followed by the name of the tool.
7. With Zabbix, in **Availability of the services (Zabbix SLA)**, link each service to the business
   process it supports. OpManager, LibreNMS, PRTG and Centreon provide no SLA through the calls read:
   this frame is then hidden. Hosts not matched with an asset are listed apart.
8. What each other tool provides:
   - **OpManager**: a device is matched by its name or its IP address (no serial number in the
     device list); an alarm back to "Clear" shows as resolved, with no known duration, because
     OpManager only gives the time of its last change.
   - **LibreNMS**: a device is matched by its name, its IP address or its **serial number**; a
     disabled or ignored device is not monitored, an unreachable device is unavailable. The
     severity comes from the alert rule (critical or warning). Only open alerts are read: an alert
     back to normal disappears at the next reading.
   - **PRTG**: only the devices and the sensors in an alarm state are read. A device is matched by
     its name or its IP address; when paused, it is not monitored. A Down sensor gives a
     high-severity problem, a Warning or Unusual sensor an average one; "Down (acknowledged)" shows
     as acknowledged. A device's status sums up its sensors: a disk sensor in alarm does not make
     the device unavailable. The time shown is the sensor's last check, not necessarily the start
     of the problem.
   - **Centreon**: the hosts, the confirmed problems (HARD states) and the host downtimes are read. A
     host is matched by its name or its IP address, and only if a **single** asset matches: otherwise
     it stays in the list of hosts not matched. DOWN host and CRITICAL service: highest severity;
     UNREACHABLE host and WARNING service: average; UNKNOWN service (failed probe): warning. An
     UNREACHABLE host often depends on a parent device that is down: it is not counted as
     unreachable by the plugin. A PENDING host has the badge "Not checked yet" and no availability is
     shown for it. A current or planned maintenance is shown with its dates; a problem during a
     maintenance has a badge, but is still counted, including in the estimated availability. A
     CRITICAL service also counts in this estimate, even when the host answers.
9. On the record of controls A.8.16, A.8.6 and A.5.30, the "Monitoring (NMS)" frame shows the
   coverage, the saturations or the availability, with the date of the reading and the tool read.
   Computers, network devices and business processes have a "Monitoring (NMS)" tab, and risk
   indicators offer three sources: service availability of the month, open high-severity problems,
   critical assets not monitored.
