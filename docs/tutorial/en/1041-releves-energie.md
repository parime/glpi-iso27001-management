### Recording energy consumption

The **Energy consumption readings** page of the **Energy (ISO 50001)** section keeps the energy
actually consumed, period by period. It is used to measure the indicators and to know where the
organisation stands against the thresholds of the EU directive.

1. From the form of an energy use, **Enter a consumption reading** opens a reading already linked to
   the use, with its energy and location. Give the start and the end of the period (one year at
   most), the quantity and its unit.
2. For kWh, MWh, GWh, Wh and GJ, the equivalent in kWh is calculated. For m3 of gas, litres of fuel
   or kg of pellets, copy the kWh shown on the invoice of the supplier: the plugin does not guess the
   calorific value.
3. If useful, link the reading to an item of the GLPI inventory, for example the PDU or the rack of
   the server room whose meter gives the value.
4. For several invoices, click **Import a CSV file**: columns start, end, quantity and unit are
   required, energy, kwh, use, location, asset and comment are optional. Leave **Simulation** ticked
   to check the result, then untick it and analyse the file again. A reading already present is not
   created again; an unknown use, location or item is reported with its line number.
5. At the top of the list, the counters give the kWh and TJ of the last 12 months, the last day
   recorded and the significant uses without a recent reading. The **ISO 50001 requirements** page
   shows the recorded consumption next to the reminder of the directive.

The **Significant energy uses without a reading for 12 months** card can be added to the dashboard.
