### Comparing energy on equal terms (normalised baseline)

A mild winter or a drop in activity lowers the consumption without any progress. The normalised baseline
calculates the expected consumption from what makes it change, then compares it with the measured
consumption. It is added to the simple baseline of the indicator and does not replace it.

1. Prepare the indicator ({{step:1040-energie-iso50001}}): choose the **energy use** it follows and give
   the **baseline period**, for example from 1 January to 31 December. The readings of the use
   ({{step:1041-releves-energie}}) must be in the same entity as the indicator and cover whole months: a
   reading that runs over two months is not shared out, split it.
2. Open the **Normalised baseline** tab of the form and add one to three variables: heating degree days,
   units produced, occupied days. The plugin connects to no weather service.
3. Enter the values month by month, or import a CSV file: a "month" column (YYYY-MM or MM/YYYY) and one
   column per variable, with its name. Leave **Simulation** ticked to check, then untick it.
4. The **Calculated baselines** box shows each combination of variables: the equation, the R² (the share of
   the changes in consumption that the variables explain), the number of months and the effect of each
   variable. **Reliable**, **Fragile** or **Cannot be calculated** always comes with the reason, for
   example too few months or two variables that say the same thing.
5. Choose the equation that makes sense for your site, then **Validate and freeze this baseline**. A
   fragile result requires you to write why you accept it. The validated version no longer changes; a new
   validation creates the next version, and the previous ones can still be read with their data.
6. The following months appear in the chart and in the table by year: improvement = expected consumption
   minus measured consumption. A month colder than all those of the baseline period, or without complete
   readings, is not counted, and the reason is shown.
7. After an important change (new building, new machine), **Report a major change of the site**: the
   baseline is marked to be reviewed.

The lowest accepted R² is set in the configuration of the plugin, **Controls, audits and evidence** tab. The
default thresholds come from the [public measurement protocol of the Superior Energy Performance
programme](https://www.energy.gov/sites/prod/files/2014/05/f15/SEP_MV_Protocol.pdf) (United States
Department of Energy), not from the text of ISO 50001 or ISO 50006.
