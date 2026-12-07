### Read the NMS monitoring (controls A.8.16, A.8.6 and A.5.30)

The auditor asks how servers and services are monitored, whether they are as available as planned
and whether their capacity is followed up. The **Monitoring (NMS)** module reads your network
monitoring system **in read only**, Zabbix or ManageEngine OpManager, and matches its hosts with
the computers and network devices of GLPI; it never changes anything in the tool. It needs the
plugin right and the native read right on computers.

1. Prepare a read account in your tool:
   - **Zabbix**: Users > User roles, a role of type User whose API is limited to host.get,
     problem.get, event.get, service.get, sla.get, sla.getsli, item.get, trend.get and history.get
     (the last three for the measured availability of the hosts); Users > Users, a user with this
     role in a group that can read the host groups to monitor; Users > API tokens, a token for it.
   - **OpManager**: Settings > User Management, a read-only user on the devices to monitor, with
     REST API access enabled (disabled by default); logged in as this user, gear icon > Quick
     Links > REST API Key to copy its key.
2. Open Setup > Plugins > GRC Manager, **Connectors** tab (or the **Set up the connection** button
   of Technical security > **Monitoring (NMS)**). Choose the **NMS type** (Zabbix by default): only
   the fields of this type are shown, those of the other type are kept. Enter the address (for
   example `https://zabbix.example.test/zabbix` or `https://opmanager.example.test:8061`) and the
   token or key, choose the entity of the readings, then save; **Test the connection** checks the
   address and the secret without saving anything. The token or key is encrypted by GLPI and never
   displayed again. A server on an internal address requires allowing internal addresses (plugin
   configuration > Outgoing connections).
3. On the **Monitoring (NMS)** page, click **Read now**. A failed reading does not replace the
   previous one; the "Read automatically every day" box enables the "zabbix" automatic action (name
   kept for both tools), disabled by default.
4. In **Which assets must be monitored?**, choose the assets concerned (critical assets, servers and
   network devices, by default) and the period of the problems.
5. The counters give the rate of monitored assets, the **critical assets not monitored**, the open
   high-severity problems and the saturated assets (disk, memory, processor); with Zabbix, also the
   lowest service availability. The list of assets shows for each its monitoring, its measured
   availability, its open problems and its longest outage compared with the RTO of the business
   processes that depend on it.
6. In **Problems of the last N days**, a high-severity problem can be **proposed as a security
   incident** or turned into a **ticket**: it is only created on your click.
7. With Zabbix, in **Availability of the services (Zabbix SLA)**, link each service to the business
   process it supports. OpManager provides no SLA through the calls read: this frame is then
   hidden. Hosts not matched with an asset are listed apart.
8. With OpManager, a device is matched by its name or its IP address (no serial number in the
   device list); an alarm back to "Clear" shows as resolved, with no known duration, because
   OpManager only gives the time of its last change.
9. On the record of controls A.8.16, A.8.6 and A.5.30, the "Monitoring (NMS)" frame shows the
   coverage, the saturations or the availability, with the date of the reading and the tool read.
   Computers, network devices and business processes have a "Monitoring (NMS)" tab, and risk
   indicators offer three sources: service availability of the month, open high-severity problems,
   critical assets not monitored.
