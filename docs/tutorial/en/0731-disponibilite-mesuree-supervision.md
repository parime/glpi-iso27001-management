### Availability measured by the monitoring and critical assets not monitored (A.8.16, A.5.30)

To show the auditor the real availability of your servers, GRC Manager reads the measure of your
monitoring tool instead of deducing it from serious problems only.

1. With **Zabbix**, add to each host to follow the **ICMP Ping** template (`icmpping` item) or an
   agent template (`agent.ping` item). Give the role of the token user the `item.get`, `trend.get`
   and `history.get` methods. Zabbix keeps hourly trends for one year by default: the measure
   covers the whole chosen period as soon as the items have existed long enough.
2. In Assets > **Asset security**, **Monitoring** group, **Monitoring (NMS)** tab, click **Read
   now**. The last reading says "Availability measured for N host(s)".
3. In the list of assets, the **Availability** column says where the figure comes from: **ICMP
   ping** or **Agent ping** (measured by Zabbix over the complete hours of the period), or
   **Estimated from problems** (share of time without a high-severity problem) for a host without
   these items. An asset followed by several hosts takes the lowest one. The hosts not matched with
   an asset also show their measured availability.
4. With a tool that does not provide this measure (ManageEngine OpManager, LibreNMS, Paessler PRTG or Centreon today), the page says so
   and keeps the availability estimated from the problems.
5. Add the **Critical assets not monitored (NMS)** card to the dashboard: it leads to the
   monitoring page. In GRC > Dashboard > **Certification readiness**, the step of the statement of
   applicability shows the finding "Monitoring (NMS): N of M critical asset(s) not monitored".
6. The risk indicator "Open high-severity problems (NMS)" now only counts the problems of the
   matched assets of the perimeter: a host unknown to GLPI no longer distorts it.
