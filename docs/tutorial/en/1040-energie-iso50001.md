### Managing energy with ISO 50001

First activate the standard: plugin configuration, **General** tab, **Active standards** box, tick
**ISO 50001: energy**. Then give the profiles concerned access to the standard and the right of the
**Energy** section (**GRC Manager** tab of the profiles). The **Energy (ISO 50001)** section then
appears in the GRC menu.

1. Open **Significant energy uses** and click **Add an energy use**. Write for example "Main server
   room", the energy (electricity), the type of use, an estimate of the yearly consumption in kWh
   (invoices, meter readings, power multiplied by running hours) and the GLPI location.
2. Tick **Significant energy use** if the use weighs heavily in the consumption or can be clearly
   improved, and say why. Describe the variables that make the consumption change (outside
   temperature, production, occupancy) and the people whose work affects it. Record the date of the
   review: the next one is calculated (12 months by default).
3. From the energy use, **Follow this use with an indicator** opens an energy performance indicator
   already linked to it. Give the unit (kWh, kWh per m2, kWh per unit produced), the **energy
   baseline** (value and period, often a full year), how the values are normalised, the target and
   its date, and the data source.
4. At each measurement, replace the **last value** and its date: the trend and the change compared
   with the baseline appear at the top of the form, and the value is added to the measurements of
   the linked objective.
5. **Plan an action for this use** (or **Plan an action to improve it** from an indicator) creates an
   action of the energy action plan: owner, deadline, expected savings in kWh per year and how the
   result will be checked. Once the action is done, record the savings observed.
6. The **ISO 50001 requirements** page summarises clauses 4 to 10 in our own words and leads to the
   screen that helps answer each one. It also recalls the obligation of [Directive (EU) 2023/1791,
   Article 11](https://eur-lex.europa.eu/eli/dir/2023/1791/oj): an energy management system above an
   average yearly consumption of 85 TJ, by 11 October 2027 at the latest.

When a review was not made, a target is missed or an action is late, **Create the nonconformity**
attaches it to ISO 50001. The **Significant energy uses**, **Energy indicators to measure** and
**Overdue energy actions** cards can be added to the dashboard.
