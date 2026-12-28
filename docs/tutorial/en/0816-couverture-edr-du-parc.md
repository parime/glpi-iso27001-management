### Follow the EDR coverage of the fleet, whatever the vendor

Once at least one EDR connector has been read (SentinelOne, Sophos Central, ESET PROTECT,
CrowdStrike Falcon, Trend Vision One, or Microsoft Defender for Endpoint through workstation compliance), the plugin
brings their agents together to answer a simple question: which computers are really protected?

1. Open Assets > Asset security > **EDR coverage** (Monitoring group). The first frame gives the
   share of **computers protected by an active EDR agent**, all sources together: a computer
   followed by two vendors is counted once, and one active agent is enough. Only the computers of
   your entities are counted.
2. The next two frames count the **computers without an EDR agent** (no matched agent) and the
   **computers whose EDR agent is inactive** (matched agents, none seen recently).
3. The **EDR sources** table shows, for each vendor, whether it has been read, its number of agents,
   of active agents and of computers covered. A source never read is left out of the calculation;
   the **Open the connectors** button leads to the settings (Connectors tab of the plugin
   configuration).
4. The **Computers without an active EDR agent** table lists the gaps, inactive agents first, with
   the vendor and the date of the last contact. Deploy the agent on the computers without one and
   check those whose agent no longer reports; the rate is updated at the next reading of the
   connectors.
5. The same rate is available as the **EDR coverage of the fleet (%)** card of the dashboard and as
   a key risk indicator (KRI) source of the same name, to set a threshold and follow its trend.
   Nothing is ever sent to the vendors.
