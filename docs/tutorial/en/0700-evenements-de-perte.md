### Base risk assessment on loss history (requirement 6.1.2)

The loss event register keeps the facts: losses, near misses and gains, linked to the risks of the
register and to the GLPI tickets, problems, changes and security incidents. The last three years
suggest the likelihood and the impact of each risk.

1. In Setup > Plugins > GRC Manager, **Risks** tab, **Loss history criteria** card, give the upper
   limit of each impact level (for example Low up to 1,000, Medium up to 10,000, High up to
   100,000; Critical above). The annual frequency limits of the likelihood are proposed by default
   and can be changed in the same place.
2. Open Risk analyses > Financial losses > **Loss events** (or the tab of the same name on a risk
   form) and click **Add**: what happened, the kind (loss, near miss or
   gain), the date, the amount, the risk concerned and, optionally, the ticket, problem, change or
   security incident that documents it.
3. A solved or closed security incident appears in the **Closed security incidents to record**
   box: **Record** opens the form already filled in (title, date, risk, ticket and total of the
   costs entered on the incident), to check and save. The same button is in the incident's
   **Loss events** tab.
4. On a risk form, the **Loss events** tab compares the current assessment (residual when assessed)
   with the one the facts suggest: annual frequency of losses and near misses, largest loss compared
   with the economic impact criteria. A red box flags an underestimated risk; nothing is changed
   automatically.
5. The **Risks underestimated according to loss history** box of the page, and the dashboard card
   of the same name, list the risks to review.
6. The same tab gives the **annual loss expectancy** of the risk: number of actual losses per year
   over three years multiplied by the average loss per event (empty without a loss over the
   period). The column of the same name in the risk register can be sorted and filtered (for
   example ">10000"), and the **Annual loss expectancy by risk category** dashboard card totals it.
