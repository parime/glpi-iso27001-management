### Follow the availability and capacity of a service

For ISO/IEC 20000-1, a service is a GLPI **appliance** (Assets > Appliances). Its **Availability and
capacity** tab appears when the ISO/IEC 20000-1 framework is enabled.

1. **Target and service hours**: enter the target (for example 99.5%), choose a GLPI calendar or "All day,
   every day", and the person in charge of the service.
2. **Outages**: record each outage with its start and end. Choose an incident ticket linked to the appliance
   and leave the dates empty to use its own. Tick **Planned outage** for an announced maintenance. Without
   an end date, the outage is in progress.
3. **Availability by month**: when a month is finished and all its outages are recorded, click **Outages
   complete: confirm**. If your monitoring tool already gives the rate, enter it with the name of the tool
   and of the report.
4. **Capacity plan**: add the resources of the service (people, storage, licenses...), then a measure from
   time to time. For a GLPI license, **Read the GLPI license now** counts the assigned seats. Write down the
   action planned before saturation and record the **review of the plan**.

**How the rate is computed.** Availability = (agreed service time - unplanned outages) / agreed service
time x 100. The agreed time is all the service hours of the month, minus the planned outages that fall in
these hours. Overlapping outages count once.

**Unknown month.** No recorded outage does not prove that there was none: a month that nobody confirmed
stays "unknown". If you change one of its outages later, the month has to be confirmed again. Changing the
target does not change the months already confirmed.

**Expected saturation.** The date extends the trend of the measures of the last twelve months. It needs at
least three measures over thirty days; it is an estimate, not a certainty.

The **Regulations > Reference frameworks** page shows all the followed services under the ISO/IEC 20000-1 evidence.
The reviews to do appear in **My GRC space** of the person in charge. The period shown, the thresholds and
the delays are set in **Setup > Plugins > GRC Manager**, **Frameworks** tab.

You need the right to read the appliance and the plugin right on the regulations section. A linked ticket or
change that you cannot view is not named.
