### Follow the getting-started checklist of the configuration

Right after installation, open **Setup > Plugins > GRC Manager**: the **General** tab starts with
the **getting-started checklist**. It sums up the settings to make before using the plugin, with a
completion percentage:

1. **Choose the standards to manage**: on a fresh installation, the checklist starts with the
   checkboxes of the standards (ISO/IEC 27001, ISO 9001, ISO 14001, ISO 45001, TAPA, GDPR). Tick
   the ones you manage, then click **Confirm the standards**. Keep at least one: with no box
   ticked, nothing is changed and a message says so. The choice is the one of the **Active
   standards** box, further down in the same tab; once the step is done, its standards show as
   badges and the **Open the setting** button leads to that box to change them. After an update,
   the step is already done: your standards stay the ones you were using.
2. **Choose the frameworks**: tick the ones your organisation follows and save.
3. **Validate the risk matrix**: check the probability x impact grid, its size and its labels,
   then save it, even unchanged.
4. **Give the rights to a profile**: after installation, only Super-Admin can use the plugin;
   open a profile, then its GRC Manager tab.
5. **Choose the CISO group**: its members can see every audit and its documents.
6. **Test at least one connector** (SentinelOne, an NMS such as Zabbix, OpManager, LibreNMS, PRTG or Centreon, Uptime Kuma, GitHub or GitLab,
   endoflife.date): the step is done after a first successful read.
7. **Scope the Statement of Applicability**: answer every question of the **SoA scoping** screen,
   in the GRC menu.

The steps follow the chosen standards. Without ISO/IEC 27001 (ISO 9001 alone, for example), the
checklist asks neither for the CISO group, nor for a connector test, nor for the SoA scoping; the
**Choose the group of each role** step replaces them: give a group to each role offered by your
standards (management system manager, DPO with the GDPR).

Apart from the choice of the standards, each step is read from what is already set up: the
checklist changes nothing. The **Open the
setting** button leads to the relevant tab. Once everything is done, the checklist folds into one
line. The configuration page only holds settings: registers and dashboards are in the menu.
