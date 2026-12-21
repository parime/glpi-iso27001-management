### Put a financial figure on the risks (requirements 6.1.2 and 6.1.3)

The probability x impact matrix does not say how much a risk can cost. The optional financial
estimate turns a risk into an estimated annual loss, before and after treatment, and compares the
cost of the treatment actions with the loss they avoid. It does not change the assessment of the
risk.

1. In Setup > Plugins > GRC Manager, **Risks** tab, **Financial estimate of the risks** box, tick
   **Enable the financial estimate of the risks** and check the currency (three-letter code, EUR by
   default). Amounts use the number format of GLPI.
2. Open a risk, **Financial estimate** tab. In the **Before treatment** column, give how many times
   a year the feared event can happen (0.5 = once every two years) and what it would cost each
   time: minimum, most likely and maximum loss. Only the frequency and the most likely loss are
   required.
3. In the **After treatment** column, give what changes once the treatment plan is done (often the
   frequency); an empty box keeps the value before treatment. Save.
4. The top box gives the **estimated annual loss** before and after treatment and the **loss
   avoided**. The **References** box shows, separately, the annual loss expectancy from the loss
   events actually recorded (step {{step:0700-evenements-de-perte}}) and the financial impact rated in
   the business impact analysis of the threatened processes: if the actual losses exceed the
   estimate after treatment, review the estimate.
5. Under **Return on investment of the treatment actions**, give the cost of each action over its
   first year and the share of the reduction it brings (the shares of a risk add up to 100% at
   most). The plugin shows the loss avoided per year, the return on investment and the payback
   time of each action, then of the whole plan.
6. **How is it calculated?**, at the bottom of the tab: loss per event = (minimum + 4 x most likely
   + maximum) / 6 (three-point PERT estimate), annual loss = frequency x loss per event (split used
   by the FAIR method), return on investment = (loss avoided - cost) / cost (ENISA's ROSI).
7. The risk register has two sortable columns, **Estimated annual loss before treatment** and
   **after treatment**. The **Estimated annual exposure by risk category** dashboard cards (before
   and after treatment) and the last page of the risk register PDF total the open risks by
   category.
